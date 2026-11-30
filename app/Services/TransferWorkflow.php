<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\ProjectManagerModel;
use App\Models\ProjectModel;
use App\Models\ProposalModel;
use App\Models\SettingModel;
use App\Models\TransferAuditModel;
use App\Models\TransferModel;
use App\Models\TransferWorkerModel;
use App\Models\WorkerModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use InvalidArgumentException;
use Throwable;

/**
 * Transfer state machine:
 *   raise -> Awaiting sending PM -> Awaiting receiving PM -> Completed
 *   reject (from either Awaiting state) -> Rejected
 *
 * No double allocation (three layers; only the last two are needed for correctness):
 *   0. Redis SET NX per worker (WorkerLock) rejects obvious collisions early; skipped if Redis is down.
 *   1. raise() locks the chosen worker rows (SELECT ... FOR UPDATE), so overlapping
 *      raises queue up and the second one sees the first one's holds.
 *   2. transfer_workers.active_worker_id is UNIQUE, so even a code path that skips
 *      the lock cannot hold a worker twice. Duplicate key -> 409 WORKERS_LOCKED.
 *
 * $user is the session user: ['id' => int, 'name' => string, 'role' => string].
 */
class TransferWorkflow
{
    private BaseConnection $db;

    public function __construct(
        private readonly TransferValidator $validator = new TransferValidator(),
        private readonly TransferModel $transfers = new TransferModel(),
        private readonly TransferWorkerModel $holds = new TransferWorkerModel(),
        private readonly TransferAuditModel $audits = new TransferAuditModel(),
        private readonly WorkerModel $workers = new WorkerModel(),
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly ProjectManagerModel $managers = new ProjectManagerModel(),
        private readonly ProposalModel $proposals = new ProposalModel(),
        private readonly SettingModel $settings = new SettingModel(),
        ?BaseConnection $db = null,
        private readonly ?WorkerLock $lock = null,
    ) {
        $this->db = $db ?? db_connect();
    }

    /** Raises a transfer from a stored proposal. */
    public function raiseFromProposal(array $user, int $proposalId): array
    {
        $p = $this->proposals->find($proposalId) ?? throw WorkflowException::notFound('Proposal');
        $batch = $this->db->table('proposal_batches')->where('id', $p['batch_id'])->get()->getRowArray();

        return $this->raise(
            $user,
            (int) $batch['week_id'],
            (int) $p['from_project_id'],
            (int) $p['to_project_id'],
            (int) $p['trade_id'],
            $this->proposals->workerIds($proposalId),
            $proposalId,
            "Raised from proposal {$p['code']}."
        );
    }

    /**
     * Raises a transfer from an explicit worker list. Re-validates under lock.
     *
     * @param list<int> $workerIds
     */
    public function raise(array $user, int $weekId, int $fromId, int $toId, int $tradeId, array $workerIds, ?int $proposalId = null, string $note = 'Raised.'): array
    {
        if (! in_array($user['role'], ['planner', 'admin'], true)) {
            throw WorkflowException::forbidden('Only planners can raise transfers.');
        }

        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));
        sort($workerIds);

        // Fast path: Redis lock per worker. Skipped silently if Redis is unavailable.
        $lock  = $this->lock ?? new WorkerLock();
        $taken = $lock->acquire($workerIds);
        if ($taken !== []) {
            throw WorkflowException::workersLocked(array_column($this->workers->findWithTrade($taken), 'code'));
        }

        $this->db->transBegin();

        try {
            // Lock order is always plan rows, then worker rows, so concurrent raises cannot deadlock.
            // Plan rows: serialises raises touching the same source/destination cell, so two
            // raises with different workers cannot both pass the overfill or keeps-plan rule.
            $this->db->query(
                'SELECT id FROM deployment_plans WHERE week_id = ? AND trade_id = ? AND project_id IN ? ORDER BY id FOR UPDATE',
                [$weekId, $tradeId, [$fromId, $toId]]
            );

            if ($workerIds !== []) {
                // Worker rows: serialises raises that share any worker. Released at commit/rollback.
                $this->db->query('SELECT id FROM workers WHERE id IN ? FOR UPDATE', [$workerIds]);
            }

            try {
                $result = $this->validator->validate($weekId, $fromId, $toId, $tradeId, $workerIds);
            } catch (InvalidArgumentException $e) {
                throw WorkflowException::invalidInput($e->getMessage());
            }

            if (! $result['approvable']) {
                $failed = array_column(array_filter($result['checks'], static fn ($c) => ! $c['passed']), 'rule');

                // Any worker held by another transfer -> 409 (per the contract), with the checks attached.
                if (in_array(TransferValidator::NOT_IN_OPEN_TRANSFER, $failed, true)) {
                    throw WorkflowException::workersLocked(array_keys($this->heldCodes($workerIds)), $result['checks']);
                }

                throw WorkflowException::validationFailed($result['checks']);
            }

            $now  = date('Y-m-d H:i:s');
            $code = $this->nextCode();

            $this->transfers->insert([
                'code'            => $code,
                'proposal_id'     => $proposalId,
                'week_id'         => $weekId,
                'from_project_id' => $fromId,
                'to_project_id'   => $toId,
                'trade_id'        => $tradeId,
                'status'          => TransferModel::AWAITING_SENDING,
                'created_by'      => $user['id'],
            ]);
            $transferId = (int) $this->transfers->getInsertID();

            // Final guard: UNIQUE(active_worker_id). Works whether DBDebug throws or returns false.
            $duplicate = false;

            try {
                $ok = $this->db->table('transfer_workers')->insertBatch(array_map(
                    static fn (int $id): array => [
                        'transfer_id'      => $transferId,
                        'worker_id'        => $id,
                        'active_worker_id' => $id,
                        'created_at'       => $now,
                    ],
                    $workerIds
                ));

                if ($ok === false) {
                    $duplicate = (int) ($this->db->error()['code'] ?? 0) === 1062
                        ?: throw new \RuntimeException('Could not save transfer workers.');
                }
            } catch (DatabaseException $e) {
                $duplicate = $this->isDuplicate($e) ?: throw $e;
            }

            if ($duplicate) {
                throw WorkflowException::workersLocked(array_keys($this->heldCodes($workerIds)));
            }

            $this->audit($transferId, $user, 'planner', 'raised', null, TransferModel::AWAITING_SENDING,
                $note . ' All ' . count($result['checks']) . ' checks passed.');

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        } finally {
            $lock->release();
        }

        return $this->transfers->find($transferId);
    }

    /** Approves the current step as the caller's role. Moves headcount on the final step. */
    public function approve(array $user, int $transferId): array
    {
        $this->db->transBegin();

        try {
            $t = $this->lockTransfer($transferId);

            [$role, $projectId, $next] = match ($t['status']) {
                TransferModel::AWAITING_SENDING   => ['sending PM', (int) $t['from_project_id'], TransferModel::AWAITING_RECEIVING],
                TransferModel::AWAITING_RECEIVING => ['receiving PM', (int) $t['to_project_id'], TransferModel::COMPLETED],
                default                           => throw WorkflowException::invalidState($t['status'], 'approve'),
            };

            $this->assertManager($user, $projectId, $role);

            $update = ['status' => $next];
            $note   = 'Approved.';

            if ($next === TransferModel::COMPLETED) {
                $ids = $this->holds->workerIds($transferId);
                $this->workers->moveTo($ids, (int) $t['to_project_id']);
                $this->holds->release($transferId);

                $update['completed_at'] = date('Y-m-d H:i:s');
                $to   = $this->projects->find($t['to_project_id']);
                $note = 'Approved. ' . count($ids) . " workers moved to {$to['name']} from Monday.";
            }

            $this->transfers->update($transferId, $update);
            $this->audit($transferId, $user, $role, $next === TransferModel::COMPLETED ? 'completed' : 'approved', $t['status'], $next, $note);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return $this->transfers->find($transferId);
    }

    /** Rejects an open transfer with a reason and releases its workers at once. */
    public function reject(array $user, int $transferId, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw WorkflowException::invalidInput('A reason of 3 to 255 characters is required.');
        }

        $this->db->transBegin();

        try {
            $t = $this->lockTransfer($transferId);

            if (! in_array($t['status'], TransferModel::OPEN_STATUSES, true)) {
                throw WorkflowException::invalidState($t['status'], 'reject');
            }

            // The PM whose step it is, the planner who raised it, or an admin.
            $stepProject = $t['status'] === TransferModel::AWAITING_SENDING ? (int) $t['from_project_id'] : (int) $t['to_project_id'];
            $role        = $t['status'] === TransferModel::AWAITING_SENDING ? 'sending PM' : 'receiving PM';
            $isRaiser    = (int) $t['created_by'] === (int) $user['id'];

            if ($isRaiser && $user['role'] !== 'admin') {
                $role = 'planner';
            } else {
                $this->assertManager($user, $stepProject, $role);
            }

            $this->holds->release($transferId);
            $this->transfers->update($transferId, ['status' => TransferModel::REJECTED, 'reject_reason' => $reason]);
            $this->audit($transferId, $user, $role, 'rejected', $t['status'], TransferModel::REJECTED, "Rejected: {$reason}. Worker holds released.");

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        return $this->transfers->find($transferId);
    }

    public function history(int $transferId): array
    {
        $this->transfers->find($transferId) ?? throw WorkflowException::notFound('Transfer');

        return $this->audits->forTransfer($transferId);
    }

    // ---------------------------------------------------------------------

    private function lockTransfer(int $id): array
    {
        $row = $this->db->query('SELECT * FROM transfers WHERE id = ? FOR UPDATE', [$id])->getRowArray();

        return $row ?? throw WorkflowException::notFound('Transfer');
    }

    private function assertManager(array $user, int $projectId, string $role): void
    {
        if ($user['role'] === 'admin') {
            return;
        }

        if ($user['role'] !== 'project_manager' || ! $this->managers->isManager((int) $user['id'], $projectId)) {
            $project = $this->projects->find($projectId);

            throw WorkflowException::wrongApprover("Only the {$role} ({$project['name']}) can do this step.");
        }
    }

    /** Next TR-YYYY-NNNN, using the settings row as a locked counter. */
    private function nextCode(): string
    {
        $row  = $this->db->query("SELECT value FROM settings WHERE `key` = 'transfer_seq' FOR UPDATE")->getRowArray();
        $next = (int) ($row['value'] ?? 0) + 1;
        $this->settings->setValue('transfer_seq', (string) $next);

        $prefix = $this->settings->getValue('transfer_prefix', 'TR');

        return sprintf('%s-%s-%04d', $prefix, date('Y'), $next);
    }

    /** @return array<string, string> worker code => transfer code */
    private function heldCodes(array $workerIds): array
    {
        $held = $this->holds->heldBy($workerIds);
        $out  = [];
        foreach ($this->workers->findWithTrade(array_keys($held)) as $id => $w) {
            $out[$w['code']] = $held[$id];
        }

        return $out;
    }

    private function isDuplicate(DatabaseException $e): bool
    {
        return $e->getCode() === 1062 || str_contains($e->getMessage(), 'Duplicate entry');
    }

    private function audit(int $transferId, array $user, string $actedAs, string $action, ?string $from, ?string $to, string $note): void
    {
        $this->audits->insert([
            'transfer_id' => $transferId,
            'user_id'     => $user['id'],
            'acted_as'    => $actedAs,
            'action'      => $action,
            'from_status' => $from,
            'to_status'   => $to,
            'note'        => $note,
        ]);
    }
}
