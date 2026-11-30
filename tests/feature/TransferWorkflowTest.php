<?php

namespace Tests\Feature;

use App\Exceptions\WorkflowException;
use App\Models\ProjectModel;
use App\Models\ProposalModel;
use App\Models\TradeModel;
use App\Models\TransferAuditModel;
use App\Models\TransferWorkerModel;
use App\Models\UserModel;
use App\Models\WeekModel;
use App\Services\GapService;
use App\Services\TransferWorkflow;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * State machine, roles, holds and headcount, against the c360_mrp_test database
 * (migrated and seeded fresh for every test).
 */
final class TransferWorkflowTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = null; // run App migrations
    protected $seed      = 'DatabaseSeeder';
    protected $basePath  = APPPATH . 'Database';

    private TransferWorkflow $wf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wf = new TransferWorkflow();
    }

    private function user(string $employeeId): array
    {
        $u = (new UserModel())->findActiveByEmployeeId($employeeId);

        return ['id' => (int) $u['id'], 'name' => $u['name'], 'role' => $u['role']];
    }

    private function proposalId(string $code): int
    {
        return (int) (new ProposalModel())->where('code', $code)->first()['id'];
    }

    private function cell(string $project, string $trade): array
    {
        $week = (new WeekModel())->findByCode('2026-W49');
        $p    = (new ProjectModel())->findByCode($project);
        $t    = (new TradeModel())->where('name', $trade)->first();

        return (new GapService())->forWeek((int) $week['id'])['cells'][$p['id']][$t['id']];
    }

    private function expectWorkflowError(string $code, callable $fn): WorkflowException
    {
        try {
            $fn();
        } catch (WorkflowException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());

            return $e;
        }
        $this->fail("Expected {$code}");
    }

    public function testRaiseHoldsWorkersAndAudits(): void
    {
        $t = $this->wf->raiseFromProposal($this->user('SC10482'), $this->proposalId('P1'));

        $this->assertSame('TR-' . date('Y') . '-0042', $t['code']);
        $this->assertSame('Awaiting sending PM', $t['status']);
        $this->assertSame(12, (new TransferWorkerModel())->countHeld());
        $this->assertCount(1, (new TransferAuditModel())->forTransfer((int) $t['id']));
    }

    public function testUnsafeProposalIsRefusedAtRaise(): void
    {
        $e = $this->expectWorkflowError('VALIDATION_FAILED', fn () => $this->wf->raiseFromProposal($this->user('SC10482'), $this->proposalId('P3')));

        $this->assertSame(422, $e->status);
        $this->assertSame(0, (new TransferWorkerModel())->countHeld());
    }

    public function testOnlyPlannersRaise(): void
    {
        $this->expectWorkflowError('FORBIDDEN', fn () => $this->wf->raiseFromProposal($this->user('SC20001'), $this->proposalId('P1')));
    }

    public function testOverlappingRaiseGetsWorkersLocked(): void
    {
        $planner = $this->user('SC10482');
        $this->wf->raiseFromProposal($planner, $this->proposalId('P1'));

        $e = $this->expectWorkflowError('WORKERS_LOCKED', fn () => $this->wf->raiseFromProposal($planner, $this->proposalId('P1')));

        $this->assertSame(409, $e->status);
        $this->assertCount(12, $e->details['workerIds']);
        $this->assertContains('W-10210', $e->details['workerIds']);
    }

    public function testFullApprovalMovesHeadcountAndReleasesHolds(): void
    {
        $t  = $this->wf->raiseFromProposal($this->user('SC10482'), $this->proposalId('P1'));
        $id = (int) $t['id'];

        $this->assertSame('Awaiting receiving PM', $this->wf->approve($this->user('SC20001'), $id)['status']); // Hartland II PM
        $this->assertSame(['required' => 120, 'deployed' => 134, 'delta' => 14], $this->cell('HTL2', 'Mason'), 'No move before final approval');

        $done = $this->wf->approve($this->user('SC20005'), $id); // Elwood PM

        $this->assertSame('Completed', $done['status']);
        $this->assertNotNull($done['completed_at']);
        $this->assertSame(['required' => 120, 'deployed' => 122, 'delta' => 2], $this->cell('HTL2', 'Mason'));
        $this->assertSame(['required' => 85, 'deployed' => 83, 'delta' => -2], $this->cell('ELW', 'Mason'));
        $this->assertSame(0, (new TransferWorkerModel())->countHeld());

        $audit = (new TransferAuditModel())->forTransfer($id);
        $this->assertSame(['raised', 'approved', 'completed'], array_column($audit, 'action'));
        $this->assertSame('Approved. 12 workers moved to Sobha Elwood from Monday.', $audit[2]['note']);
    }

    public function testApproverMustBeThePmForTheStep(): void
    {
        $id = (int) $this->wf->raiseFromProposal($this->user('SC10482'), $this->proposalId('P1'))['id'];

        $this->expectWorkflowError('WRONG_APPROVER', fn () => $this->wf->approve($this->user('SC10482'), $id)); // planner
        $e = $this->expectWorkflowError('WRONG_APPROVER', fn () => $this->wf->approve($this->user('SC20005'), $id)); // receiving PM too early
        $this->assertSame(403, $e->status);
    }

    public function testApproveAfterCompletionIsInvalidState(): void
    {
        $id = (int) $this->wf->raiseFromProposal($this->user('SC10482'), $this->proposalId('P1'))['id'];
        $this->wf->approve($this->user('SC20001'), $id);
        $this->wf->approve($this->user('SC20005'), $id);

        $e = $this->expectWorkflowError('INVALID_STATE', fn () => $this->wf->approve($this->user('SC00001'), $id));
        $this->assertSame(409, $e->status);
    }

    public function testRejectReleasesWorkersImmediately(): void
    {
        $planner = $this->user('SC10482');
        $id      = (int) $this->wf->raiseFromProposal($planner, $this->proposalId('P1'))['id'];

        $this->expectWorkflowError('INVALID_INPUT', fn () => $this->wf->reject($this->user('SC20001'), $id, ' '));

        $r = $this->wf->reject($this->user('SC20001'), $id, 'Crew needed for pour on Tuesday');

        $this->assertSame('Rejected', $r['status']);
        $this->assertSame(0, (new TransferWorkerModel())->countHeld());
        $this->expectWorkflowError('INVALID_STATE', fn () => $this->wf->reject($this->user('SC20001'), $id, 'Again please'));

        // Same workers can be raised again straight away.
        $again = $this->wf->raiseFromProposal($planner, $this->proposalId('P1'));
        $this->assertSame('TR-' . date('Y') . '-0043', $again['code']);
    }

    public function testInboundWorkersBlockOverfillingTheDestination(): void
    {
        // Seahaven steel fixers: 60 required, 48 deployed (12 short). P4 holds 6 for it.
        $planner = $this->user('SC10482');
        $this->wf->raiseFromProposal($planner, $this->proposalId('P4'));

        // 6 of Sobha One's spare steel fixers (61 vs 55) fill the remaining 6 exactly...
        $week = (new WeekModel())->findByCode('2026-W49');
        $one  = (new ProjectModel())->findByCode('ONE');
        $sea  = (new ProjectModel())->findByCode('SEA');
        $sf   = (new TradeModel())->where('name', 'Steel fixer')->first();
        $ids  = (new ProposalModel())->workerIds($this->proposalId('P3'));

        $ok = $this->wf->raise($planner, (int) $week['id'], (int) $one['id'], (int) $sea['id'], (int) $sf['id'], array_slice($ids, 0, 6));
        $this->assertSame('Awaiting sending PM', $ok['status']);

        // ...and now Seahaven has 12 on the way, so even 1 more from elsewhere must fail TARGET_NOT_OVERFILLED.
        $htl2 = (new ProjectModel())->findByCode('HTL2');
        $spare = db_connect()->table('workers')->select('id')
            ->where(['project_id' => $htl2['id'], 'trade_id' => $sf['id']])->get(1)->getRowArray();
        $e = $this->expectWorkflowError('VALIDATION_FAILED', fn () => $this->wf->raise($planner, (int) $week['id'], (int) $htl2['id'], (int) $sea['id'], (int) $sf['id'], [(int) $spare['id']]));

        $failed = array_column(array_filter($e->details['checks'], static fn ($c) => ! $c['passed']), 'rule');
        $this->assertContains('TARGET_NOT_OVERFILLED', $failed);
    }
}
