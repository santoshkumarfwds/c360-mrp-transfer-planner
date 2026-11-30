<?php

namespace App\Controllers\Api;

use App\Exceptions\WorkflowException;
use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\TransferModel;
use App\Models\WorkerModel;
use App\Services\TransferWorkflow;

class Transfers extends ApiController
{
    /** GET api/mrp/transfers?status=open */
    public function index()
    {
        $rows = (new TransferModel())->listing($this->request->getGet('status'));

        // project_id => PM names, for "current approver".
        $pms = [];
        foreach (db_connect()->table('project_managers pm')->select('pm.project_id, u.employee_id, u.name')
            ->join('users u', 'u.id = pm.user_id')->where('u.is_active', 1)->get()->getResultArray() as $r) {
            $pms[(int) $r['project_id']][] = ['employeeId' => $r['employee_id'], 'name' => $r['name']];
        }

        return $this->respond(array_map(static function ($t) use ($pms) {
            $approver = match ($t['status']) {
                TransferModel::AWAITING_SENDING   => ['role' => 'sending PM', 'project' => $t['from_name'], 'users' => $pms[(int) $t['from_project_id']] ?? []],
                TransferModel::AWAITING_RECEIVING => ['role' => 'receiving PM', 'project' => $t['to_name'], 'users' => $pms[(int) $t['to_project_id']] ?? []],
                default                           => null,
            };

            return [
                'id'              => (int) $t['id'],
                'code'            => $t['code'],
                'from'            => $t['from_name'],
                'to'              => $t['to_name'],
                'fromCode'        => $t['from_code'],
                'toCode'          => $t['to_code'],
                'trade'           => $t['trade_name'],
                'workerCount'     => (int) $t['worker_count'],
                'status'          => $t['status'],
                'rejectReason'    => $t['reject_reason'],
                'currentApprover' => $approver,
                'createdBy'       => $t['created_by_emp'],
                'createdAt'       => $t['created_at'],
            ];
        }, $rows));
    }

    /**
     * POST api/mrp/transfers
     *   {proposal_id}
     *   or {week, from, to, trade, worker_ids[]} with project codes, trade name and worker codes.
     */
    public function create()
    {
        $wf = new TransferWorkflow();

        try {
            if ($this->request->getPost('proposal_id') !== null) {
                if (! $this->validate(['proposal_id' => 'required|is_natural_no_zero'])) {
                    return $this->error(422, 'INVALID_INPUT', implode(' ', $this->validator->getErrors()));
                }

                $t = $wf->raiseFromProposal($this->actor(), (int) $this->request->getPost('proposal_id'));
            } else {
                $rules = [
                    'from'         => 'required|alpha_numeric|max_length[10]',
                    'to'           => 'required|alpha_numeric|max_length[10]|differs[from]',
                    'trade'        => 'required|max_length[60]',
                    'worker_ids'   => 'required',
                    'worker_ids.*' => 'required|max_length[20]',
                ];
                if (! $this->validate($rules)) {
                    return $this->error(422, 'INVALID_INPUT', implode(' ', $this->validator->getErrors()));
                }

                $week  = $this->week();
                $from  = (new ProjectModel())->findByCode((string) $this->request->getPost('from'));
                $to    = (new ProjectModel())->findByCode((string) $this->request->getPost('to'));
                $trade = (new TradeModel())->where('name', (string) $this->request->getPost('trade'))->first();
                $codes = array_unique((array) $this->request->getPost('worker_ids'));
                $ids   = array_column((new WorkerModel())->select('id')->whereIn('code', $codes)->findAll(), 'id');

                if (! $week || ! $from || ! $to || ! $trade || count($ids) !== count($codes)) {
                    return $this->error(422, 'INVALID_INPUT', 'Unknown week, project, trade or worker.');
                }

                $t = $wf->raise($this->actor(), (int) $week['id'], (int) $from['id'], (int) $to['id'], (int) $trade['id'], $ids);
            }
        } catch (WorkflowException $e) {
            return $this->fromException($e);
        }

        return $this->respondCreated(['transfer' => $t, 'message' => "{$t['code']} raised. Workers are now held for this transfer."]);
    }

    /** POST api/mrp/transfers/{id}/approve */
    public function approve(int $id)
    {
        try {
            $t = (new TransferWorkflow())->approve($this->actor(), $id);
        } catch (WorkflowException $e) {
            return $this->fromException($e);
        }

        $msg = $t['status'] === TransferModel::COMPLETED
            ? "{$t['code']} completed. Deployment gaps updated."
            : "{$t['code']} approved by sending PM.";

        return $this->respond(['transfer' => $t, 'message' => $msg]);
    }

    /** POST api/mrp/transfers/{id}/reject  {reason} */
    public function reject(int $id)
    {
        try {
            $t = (new TransferWorkflow())->reject($this->actor(), $id, (string) $this->request->getPost('reason'));
        } catch (WorkflowException $e) {
            return $this->fromException($e);
        }

        return $this->respond(['transfer' => $t, 'message' => "{$t['code']} rejected. Workers released."]);
    }

    /** GET api/mrp/transfers/{id}/audit */
    public function audit(int $id)
    {
        try {
            $rows = (new TransferWorkflow())->history($id);
        } catch (WorkflowException $e) {
            return $this->fromException($e);
        }

        return $this->respond(array_map(static fn ($a) => [
            'at'     => $a['created_at'],
            'who'    => trim(($a['user_name'] ?? 'System') . ($a['acted_as'] ? ' as ' . $a['acted_as'] : '')),
            'action' => $a['action'],
            'from'   => $a['from_status'],
            'to'     => $a['to_status'],
            'note'   => $a['note'],
        ], $rows));
    }
}
