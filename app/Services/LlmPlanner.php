<?php

namespace App\Services;

use Anthropic\Client;
use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\WorkerModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Suggestion engine on the Claude API with tool calling.
 *
 * Claude reads live data through three tools (gaps, available workers, site
 * distances) and hands back its proposals through a fourth, submit_proposals; the server
 * resolves every code and id it returns against the database (no strict mode: the
 * SDK's schema model drops additionalProperties, which strict tools require).
 * It never writes anything: SuggestionService stores the proposals and the
 * TransferValidator decides which ones can be raised.
 *
 * Any failure (no key, API error, refusal, deadline, malformed output) throws,
 * and SuggestionService falls back to the rule-based planner.
 *
 * Config (.env): ANTHROPIC_API_KEY, optional anthropic.model, anthropic.deadlineSeconds.
 */
class LlmPlanner
{
    private const MAX_TURNS = 8;

    private BaseConnection $db;

    public function __construct(
        private readonly GapService $gaps = new GapService(),
        private readonly DistanceService $distance = new DistanceService(),
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly TradeModel $trades = new TradeModel(),
        private readonly WorkerModel $workers = new WorkerModel(),
        private ?Client $client = null,
        ?BaseConnection $db = null,
    ) {
        $this->db = $db ?? db_connect();
    }

    /** True when an API key is configured. */
    public static function configured(): bool
    {
        return trim((string) (getenv('ANTHROPIC_API_KEY') ?: '')) !== '';
    }

    public static function model(): string
    {
        return (string) (env('anthropic.model') ?: 'claude-opus-5-5');
    }

    /**
     * @return array{proposals: list<array{from: int, to: int, trade: int, ids: list<int>, reason: string}>, trace: list<array>}
     */
    public function plan(array $week): array
    {
        if (! self::configured()) {
            throw new RuntimeException('ANTHROPIC_API_KEY is not set');
        }

        $this->client ??= new Client(apiKey: getenv('ANTHROPIC_API_KEY'));
        $deadline = microtime(true) + (float) (env('anthropic.deadlineSeconds') ?: 90);
        @set_time_limit((int) ceil($deadline - microtime(true)) + 30);

        $projects = $this->projects->active();
        $trades   = $this->trades->ordered();
        $ctx      = [
            'week'     => $week,
            'projects' => array_column($projects, null, 'code'),
            'trades'   => array_column($trades, null, 'name'),
        ];

        $messages = [[
            'role'    => 'user',
            'content' => "Plan crew transfers for {$week['code']} ({$week['start_date']} to {$week['end_date']}). "
                . 'Projects: ' . implode(', ', array_map(static fn ($p) => "{$p['code']} = {$p['name']}", $projects)) . '. '
                . 'Trades: ' . implode(', ', array_column($trades, 'name')) . '.',
        ]];

        $trace = [];

        for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('LLM planner deadline exceeded');
            }

            $t0       = microtime(true);
            $response = $this->client->beta->messages->create(
                model: self::model(),
                maxTokens: 16000,
                system: self::SYSTEM_PROMPT,
                tools: self::tools(),
                messages: $messages,
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
            $ms = (int) round((microtime(true) - $t0) * 1000);

            log_message('info', sprintf(
                'claude call model=%s stop=%s in=%d out=%d cache_read=%d ms=%d',
                self::model(),
                (string) $response->stopReason,
                (int) ($response->usage->inputTokens ?? 0),
                (int) ($response->usage->outputTokens ?? 0),
                (int) ($response->usage->cacheReadInputTokens ?? 0),
                $ms
            ));

            $trace[] = ['tool' => 'claude:' . self::model(), 'args' => ['turn' => $turn + 1, 'stop' => (string) $response->stopReason], 'ms' => $ms];

            if ($response->stopReason === 'refusal') {
                throw new RuntimeException('Model declined the request');
            }
            if ($response->stopReason === 'max_tokens') {
                throw new RuntimeException('Model output was cut off');
            }
            if ($response->stopReason !== 'tool_use') {
                throw new RuntimeException('Model finished without calling submit_proposals');
            }

            $results   = [];
            $submitted = null;

            foreach ($response->content as $block) {
                if ($block->type !== 'tool_use') {
                    continue;
                }

                $input = is_array($block->input) ? $block->input : (array) $block->input;
                $t1    = microtime(true);

                if ($block->name === 'submit_proposals') {
                    $submitted = $this->parseProposals($input, $ctx);
                    $output    = ['received' => count($submitted)];
                } else {
                    $output = $this->runTool($block->name, $input, $ctx);
                }

                $trace[]   = ['tool' => $block->name, 'args' => $block->name === 'submit_proposals' ? ['count' => count($submitted ?? [])] : $input, 'ms' => (int) round((microtime(true) - $t1) * 1000)];
                $results[] = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => json_encode($output)];
            }

            if ($submitted !== null) {
                return ['proposals' => $submitted, 'trace' => $trace];
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->content];
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        throw new RuntimeException('LLM planner used too many turns');
    }

    // ---------------------------------------------------------------------
    // Tools (read-only)

    private function runTool(string $name, array $in, array $ctx): array
    {
        return match ($name) {
            'get_deployment_gaps'   => $this->toolGaps($ctx),
            'get_available_workers' => $this->toolWorkers($in, $ctx),
            'get_site_distances'    => $this->toolDistances($ctx),
            default                 => ['error' => "Unknown tool {$name}"],
        };
    }

    private function toolGaps(array $ctx): array
    {
        $g       = $this->gaps->forWeek((int) $ctx['week']['id']);
        $inbound = $this->inbound();
        $rows    = [];

        foreach ($g['projects'] as $p) {
            foreach ($g['trades'] as $t) {
                $c      = $g['cells'][$p['id']][$t['id']];
                $rows[] = [
                    'project'  => $p['code'],
                    'trade'    => $t['name'],
                    'required' => $c['required'],
                    'deployed' => $c['deployed'],
                    'delta'    => $c['delta'],
                    'inbound'  => $inbound[$p['id']][$t['id']] ?? 0,
                ];
            }
        }

        return ['week' => $ctx['week']['code'], 'cells' => $rows, 'note' => 'delta = deployed - required; inbound = workers already held in open transfers to that site and trade'];
    }

    private function toolWorkers(array $in, array $ctx): array
    {
        $project = $ctx['projects'][$in['project'] ?? ''] ?? null;
        $trade   = $ctx['trades'][$in['trade'] ?? ''] ?? null;

        if ($project === null || $trade === null) {
            return ['error' => 'Unknown project code or trade name'];
        }

        $limit = min(50, max(1, (int) ($in['limit'] ?? 20)));
        $rows  = $this->workers->available((int) $project['id'], (int) $trade['id'], $ctx['week']['start_date'], $ctx['week']['end_date'], $limit);

        return [
            'project' => $project['code'],
            'trade'   => $trade['name'],
            'workers' => array_map(static fn ($w) => ['id' => $w['code'], 'name' => $w['name']], $rows),
            'note'    => 'Only active workers who are not on approved leave and not held by an open transfer.',
        ];
    }

    private function toolDistances(array $ctx): array
    {
        $codes = array_keys($ctx['projects']);
        $pairs = [];

        foreach ($codes as $i => $a) {
            foreach (array_slice($codes, $i + 1) as $b) {
                $pairs[] = ['a' => $a, 'b' => $b, 'km' => $this->distance->km((int) $ctx['projects'][$a]['id'], (int) $ctx['projects'][$b]['id'])];
            }
        }

        return ['pairs' => $pairs, 'threshold_km' => $this->distance->thresholdKm()];
    }

    /** Checks the model's proposals against real ids; drops anything that doesn't resolve. */
    private function parseProposals(array $in, array $ctx): array
    {
        $out = [];

        foreach ((array) ($in['proposals'] ?? []) as $p) {
            $p     = (array) $p;
            $from  = $ctx['projects'][$p['from'] ?? ''] ?? null;
            $to    = $ctx['projects'][$p['to'] ?? ''] ?? null;
            $trade = $ctx['trades'][$p['trade'] ?? ''] ?? null;
            $codes = array_values(array_unique(array_map('strval', (array) ($p['worker_ids'] ?? []))));

            if (! $from || ! $to || ! $trade || $from['id'] === $to['id'] || $codes === []) {
                continue;
            }

            $ids = array_map('intval', array_column(
                $this->workers->select('id')->whereIn('code', $codes)->findAll(),
                'id'
            ));
            if (count($ids) !== count($codes)) {
                continue; // invented worker ids
            }

            $out[] = [
                'from'   => (int) $from['id'],
                'to'     => (int) $to['id'],
                'trade'  => (int) $trade['id'],
                'ids'    => $ids,
                'reason' => mb_substr(trim((string) ($p['reason'] ?? '')), 0, 500),
            ];
        }

        return $out;
    }

    private function inbound(): array
    {
        $m = [];
        foreach ($this->db->table('transfer_workers tw')
            ->select('t.to_project_id, t.trade_id, COUNT(*) AS n')
            ->join('transfers t', 't.id = tw.transfer_id')
            ->where('tw.active_worker_id IS NOT NULL')
            ->groupBy(['t.to_project_id', 't.trade_id'])
            ->get()->getResultArray() as $r) {
            $m[(int) $r['to_project_id']][(int) $r['trade_id']] = (int) $r['n'];
        }

        return $m;
    }

    // ---------------------------------------------------------------------
    // Prompt and tool definitions (kept byte-stable so they can be cached)

    private const SYSTEM_PROMPT = <<<'TXT'
        You are the transfer planner for a construction company's Manpower Rolling Plan. Each site has a required headcount per trade for the week; deployed is how many workers are there now.

        Find sites that are short of a trade and propose moving workers of that trade from sites that are above plan. Use the tools to read live data; do not guess numbers or worker ids.

        A server-side validator checks every proposal before it can be raised, with these rules:
        1. The source site must stay at or above its required headcount after the move.
        2. The destination must not end up above its requirement, counting workers already inbound.
        3. Every worker must hold the proposal's trade.
        4. No worker may be on approved leave that week.
        5. No worker may already be held by another open transfer.
        6. Distance above the threshold is allowed but needs transport.
        Aim for proposals that pass. Prefer the nearest surplus site. Never put the same worker in two proposals. It is fine to propose nothing if nothing safe exists.

        When you have finished, call submit_proposals exactly once with all proposals. Each reason is one or two plain sentences a project manager can read.
        TXT;

    private static function tools(): array
    {
        $str = ['type' => 'string'];

        return [
            [
                'name'        => 'get_deployment_gaps',
                'description' => 'Required, deployed, delta and inbound headcount for every project and trade in the planning week.',
                'inputSchema' => ['type' => 'object', 'properties' => ['week' => $str + ['description' => 'Optional; always the planning week']]],
            ],
            [
                'name'        => 'get_available_workers',
                'description' => 'Workers of one trade at one project who are free to move this week (active, not on leave, not in an open transfer).',
                'inputSchema' => [
                    'type'                 => 'object',
                    'properties'           => [
                        'project' => $str + ['description' => 'Project code, e.g. HTL2'],
                        'trade'   => $str + ['description' => 'Trade name exactly as listed, e.g. Steel fixer'],
                        'limit'   => ['type' => 'integer', 'description' => 'Maximum workers to return, 1 to 50'],
                    ],
                    'required'             => ['project', 'trade', 'limit'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name'        => 'get_site_distances',
                'description' => 'Distance in km between every pair of projects, and the travel threshold.',
                'inputSchema' => ['type' => 'object', 'properties' => ['projects' => ['type' => 'array', 'items' => $str, 'description' => 'Optional; all projects are returned']]],
            ],
            [
                'name'         => 'submit_proposals',
                'description'  => 'Submit the final list of transfer proposals. Call once, at the end.',
                'inputSchema'  => [
                    'type'                 => 'object',
                    'properties'           => [
                        'proposals' => [
                            'type'  => 'array',
                            'items' => [
                                'type'                 => 'object',
                                'properties'           => [
                                    'from'       => $str + ['description' => 'Source project code'],
                                    'to'         => $str + ['description' => 'Destination project code'],
                                    'trade'      => $str,
                                    'worker_ids' => ['type' => 'array', 'items' => $str, 'description' => 'Worker ids from get_available_workers, e.g. W-10210'],
                                    'reason'     => $str,
                                ],
                                'required'             => ['from', 'to', 'trade', 'worker_ids', 'reason'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required'             => ['proposals'],
                    'additionalProperties' => false,
                ],
                'cacheControl' => ['type' => 'ephemeral'],
            ],
        ];
    }
}
