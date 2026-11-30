<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\UserModel;
use App\Models\WeekModel;
use App\Services\LlmPlanner;
use App\Services\SuggestionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;

/**
 * The real LlmPlanner and Anthropic PHP SDK against a local fake endpoint
 * (tests/_support/fake_anthropic.php). No network, no API key, no cost.
 */
final class LlmPlannerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = null;
    protected $seed      = 'DatabaseSeeder';
    protected $basePath  = APPPATH . 'Database';

    private const PORT = 8099;

    /** @var resource|null */
    private static $server;
    private static string $state;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$state = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fake-anthropic-' . getmypid();
        @mkdir(self::$state, 0777, true);
        putenv('FAKE_ANTHROPIC_STATE=' . self::$state);

        $cmd          = [PHP_BINARY, '-S', '127.0.0.1:' . self::PORT, SUPPORTPATH . 'fake_anthropic.php'];
        self::$server = proc_open($cmd, [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, null, null);

        for ($i = 0; $i < 50; $i++) { // wait up to 5 s for the port
            if (@fsockopen('127.0.0.1', self::PORT, $e, $s, 0.1)) {
                return;
            }
            usleep(100_000);
        }
        self::fail('Fake Anthropic server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        array_map('unlink', glob(self::$state . DIRECTORY_SEPARATOR . '*') ?: []);
        @rmdir(self::$state);
        parent::tearDownAfterClass();
    }

    private function planner(string $scenario): LlmPlanner
    {
        // Fresh turn counter and request log for this scenario.
        array_map('unlink', glob(self::$state . DIRECTORY_SEPARATOR . $scenario . '*') ?: []);
        putenv('ANTHROPIC_API_KEY=sk-ant-test-local-only');
        $client = new Client(
            apiKey: 'sk-ant-test-local-only',
            baseUrl: 'http://127.0.0.1:' . self::PORT . '/' . $scenario,
            requestOptions: ['maxRetries' => 0],
        );

        return new LlmPlanner(client: $client);
    }

    protected function tearDown(): void
    {
        putenv('ANTHROPIC_API_KEY=');
        parent::tearDown();
    }

    private function week(): array
    {
        return (new WeekModel())->findByCode('2026-W49');
    }

    private function request(string $scenario, int $n): array
    {
        return json_decode((string) file_get_contents(self::$state . DIRECTORY_SEPARATOR . "$scenario-$n.json"), true);
    }

    public function testToolLoopReturnsOnlyProposalsThatResolve(): void
    {
        $out = $this->planner('happy')->plan($this->week());

        // Invented worker and invented project are dropped; the real one is kept.
        $this->assertCount(1, $out['proposals']);
        $this->assertCount(2, $out['proposals'][0]['ids']);
        $this->assertSame(
            ['claude:claude-opus-5-5', 'get_deployment_gaps', 'get_available_workers', 'claude:claude-opus-5-5', 'submit_proposals'],
            array_column($out['trace'], 'tool')
        );
    }

    public function testRequestShapeSentToTheApi(): void
    {
        $this->planner('happy')->plan($this->week());

        $first  = $this->request('happy', 0);
        $second = $this->request('happy', 1);

        $this->assertSame('claude-opus-5-5', $first['model']);
        $this->assertSame('default', $first['fallbacks']);
        $this->assertSame(
            ['get_deployment_gaps', 'get_available_workers', 'get_site_distances', 'submit_proposals'],
            array_column($first['tools'], 'name')
        );
        $this->assertSame(['type' => 'ephemeral'], $first['tools'][3]['cache_control']);
        foreach ($first['tools'] as $t) {
            $this->assertSame('object', $t['input_schema']['type']);
            $this->assertIsArray($t['input_schema']['properties']);
            $this->assertArrayNotHasKey('strict', $t);
        }

        // Turn 2 replays the assistant turn and answers both tool calls in one user message.
        $this->assertSame(['user', 'assistant', 'user'], array_column($second['messages'], 'role'));
        $results = $second['messages'][2]['content'];
        $this->assertSame(['tool_result', 'tool_result'], array_column($results, 'type'));
        $this->assertSame(['tu_1', 'tu_2'], array_column($results, 'tool_use_id'));

        // The workers tool only offers free workers of the right site and trade.
        $workers = json_decode($results[1]['content'], true);
        $this->assertSame('HTL2', $workers['project']);
        $this->assertCount(14, $workers['workers']);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function failures(): iterable
    {
        yield 'refusal' => ['refusal', 'declined'];
        yield 'max_tokens' => ['truncated', 'cut off'];
        yield 'no submit' => ['noSubmit', 'without calling submit_proposals'];
        yield 'endless tools' => ['loop', 'too many turns'];
        yield 'HTTP 500' => ['error500', ''];
    }

    /** @dataProvider failures */
    public function testFailuresThrow(string $scenario, string $message): void
    {
        $this->expectException(\Throwable::class);
        if ($message !== '') {
            $this->expectExceptionMessage($message);
        }

        $this->planner($scenario)->plan($this->week());
    }

    /** End to end: a failing model gives a rules batch whose response says why. */
    public function testSuggestionServiceFallsBackOnModelFailure(): void
    {
        $user = (new UserModel())->findActiveByEmployeeId('SC10482');
        $r    = (new SuggestionService(llm: $this->planner('refusal')))->run((int) $this->week()['id'], (int) $user['id'], true);

        $this->assertSame('rules', $r['engine']);
        $this->assertStringContainsString('declined', (string) $r['fallback']);
    }

    public function testSuggestionServiceStoresAnLlmBatch(): void
    {
        $user = (new UserModel())->findActiveByEmployeeId('SC10482');
        $r    = (new SuggestionService(llm: $this->planner('happy')))->run((int) $this->week()['id'], (int) $user['id'], true);

        $this->assertSame('llm', $r['engine']);
        $this->assertNull($r['fallback']);
        $this->assertCount(1, $r['proposals']);
        $this->assertTrue($r['proposals'][0]['approvable'], '2 Hartland II masons to Elwood is safe');
    }
}
