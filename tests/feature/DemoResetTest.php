<?php

namespace Tests\Feature;

use App\Controllers\Demo;
use App\Models\TransferModel;
use App\Models\UserModel;
use App\Models\ProposalModel;
use App\Services\TransferWorkflow;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\ControllerTestTrait;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * "Clear demo data": rebuilds and re-seeds the database, signs the user out,
 * and refuses roles other than planner/admin.
 */
final class DemoResetTest extends CIUnitTestCase
{
    use ControllerTestTrait;
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = null;
    protected $seed      = 'DatabaseSeeder';
    protected $basePath  = APPPATH . 'Database';

    protected function setUp(): void
    {
        parent::setUp();
        \App\Libraries\AuthContext::setBearerUser(null);
    }

    private function signIn(string $employeeId): array
    {
        $u    = (new UserModel())->findActiveByEmployeeId($employeeId);
        $user = ['id' => (int) $u['id'], 'employee_id' => $u['employee_id'], 'name' => $u['name'], 'role' => $u['role'], 'via' => 'test', 'projects' => []];
        session()->set('user', $user);

        return $user;
    }

    public function testResetRemovesTransfersAndRestoresSeed(): void
    {
        $planner = $this->signIn('SC10482');
        $p1      = (int) (new ProposalModel())->where('code', 'P1')->first()['id'];
        (new TransferWorkflow())->raiseFromProposal($planner, $p1);
        $this->assertSame(1, (new TransferModel())->countAllResults());

        $result = $this->controller(Demo::class)->execute('reset');

        $result->assertStatus(200);
        $this->assertStringContainsString('Demo data cleared', $result->getJSON());
        $this->assertSame(0, (new TransferModel())->countAllResults());
        $this->assertSame(2038, db_connect()->table('workers')->countAllResults());
        $this->assertSame('41', db_connect()->table('settings')->where('key', 'transfer_seq')->get()->getRow()->value);
        $this->assertNull(session('user'), 'everyone is signed out');
    }

    public function testProjectManagersCannotReset(): void
    {
        $this->signIn('SC20001');

        $this->controller(Demo::class)->execute('reset')->assertStatus(403);
    }
}
