<?php

namespace Tests\Feature;

use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\UserModel;
use App\Models\WeekModel;
use App\Models\WorkerModel;
use App\Services\LlmPlanner;
use App\Services\SuggestionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;

/**
 * Engine selection and fallback, without calling the real API:
 * a fake LlmPlanner is injected.
 */
final class SuggestionEngineTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = null;
    protected $seed      = 'DatabaseSeeder';
    protected $basePath  = APPPATH . 'Database';

    private function weekId(string $code = '2026-W49'): int
    {
        return (int) (new WeekModel())->findByCode($code)['id'];
    }

    private function plannerId(): int
    {
        return (int) (new UserModel())->findActiveByEmployeeId('SC10482')['id'];
    }

    public function testWeek49UsesTheDemoBatchByDefault(): void
    {
        $r = (new SuggestionService())->run($this->weekId(), $this->plannerId());

        $this->assertSame('demo', $r['engine']);
        $this->assertSame(['P1', 'P2', 'P3', 'P4', 'P5', 'P6'], array_column($r['proposals'], 'code'));
        $this->assertSame([true, true, false, true, false, false], array_column($r['proposals'], 'approvable'));
    }

    public function testFallsBackToRulesWhenTheModelFails(): void
    {
        $broken = new class () extends LlmPlanner {
            public function plan(array $week): array
            {
                throw new RuntimeException('timeout after 90 s');
            }
        };

        $r = (new SuggestionService(llm: $broken))->run($this->weekId('2026-W50'), $this->plannerId(), true);

        $this->assertSame('rules', $r['engine']);
        $this->assertStringContainsString('timeout after 90 s', $r['fallback']);
        $this->assertNotEmpty($r['proposals']);
        // The rules planner only picks free workers, so nothing it proposes is blocked by leave or holds.
        foreach ($r['proposals'] as $p) {
            $failed = array_column(array_filter($p['checks'], static fn ($c) => ! $c['passed']), 'rule');
            $this->assertNotContains('WORKER_AVAILABLE', $failed);
            $this->assertNotContains('NOT_IN_OPEN_TRANSFER', $failed);
            $this->assertNotContains('TRADE_MATCH', $failed);
        }
    }

    public function testNoKeyMeansRulesWithReason(): void
    {
        if (LlmPlanner::configured()) {
            $this->markTestSkipped('ANTHROPIC_API_KEY is set in this environment.');
        }

        $r = (new SuggestionService())->run($this->weekId(), $this->plannerId(), true);

        $this->assertSame('rules', $r['engine']);
        $this->assertSame('ANTHROPIC_API_KEY is not set', $r['fallback']);
    }

    /** Model proposals are stored as an 'llm' batch and still go through the validator. */
    public function testLlmProposalsAreStoredAndValidated(): void
    {
        $sea = (int) (new ProjectModel())->findByCode('SEA')['id'];
        $one = (int) (new ProjectModel())->findByCode('ONE')['id'];
        $sf  = (int) (new TradeModel())->where('name', 'Steel fixer')->first()['id'];
        // 12 of Sobha One's steel fixers: unsafe (source drops below plan), like P3.
        $ids = array_map('intval', array_column(
            (new WorkerModel())->select('id')->where(['project_id' => $one, 'trade_id' => $sf])->orderBy('code')->findAll(12),
            'id'
        ));

        $fake = new class ($one, $sea, $sf, $ids) extends LlmPlanner {
            public function __construct(private int $from, private int $to, private int $trade, private array $ids)
            {
            }

            public function plan(array $week): array
            {
                return [
                    'proposals' => [['from' => $this->from, 'to' => $this->to, 'trade' => $this->trade, 'ids' => $this->ids, 'reason' => 'Model insists.']],
                    'trace'     => [['tool' => 'get_deployment_gaps', 'args' => [], 'ms' => 5]],
                ];
            }
        };

        $r = (new SuggestionService(llm: $fake))->run($this->weekId(), $this->plannerId(), true);

        $this->assertSame('llm', $r['engine']);
        $this->assertNull($r['fallback']);
        $this->assertCount(1, $r['proposals']);
        $this->assertFalse($r['proposals'][0]['approvable'], 'Validator must block the unsafe model proposal');
        $this->assertSame('get_deployment_gaps', $r['trace'][0]['tool']);
    }
}
