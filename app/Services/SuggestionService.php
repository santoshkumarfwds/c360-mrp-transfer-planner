<?php

namespace App\Services;

use App\Models\ProjectModel;
use App\Models\ProposalModel;
use App\Models\TradeModel;
use App\Models\TransferModel;
use App\Models\WeekModel;
use App\Models\WorkerLeaveModel;
use App\Models\WorkerModel;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use Throwable;

/**
 * "Suggest transfers". Engines, in order:
 *
 *   demo  - week 49 has a seeded batch with deliberately unsafe proposals (P3, P5, P6).
 *           Used unless the caller asks for a live run.
 *   llm   - Claude with tool calling (LlmPlanner), when ANTHROPIC_API_KEY is set.
 *   rules - deterministic planner. Used when the key is missing or the LLM path fails
 *           for any reason (API error, timeout, refusal, unparseable output); the batch
 *           note says why.
 *
 * Whatever the engine, every proposal is validated against live data on display and
 * again at raise time. The planner proposes; the validator decides.
 */
class SuggestionService
{
    private BaseConnection $db;

    public function __construct(
        private readonly GapService $gaps = new GapService(),
        private readonly TransferValidator $validator = new TransferValidator(),
        private readonly DistanceService $distance = new DistanceService(),
        private readonly ProposalModel $proposals = new ProposalModel(),
        private readonly TransferModel $transfers = new TransferModel(),
        private readonly WorkerModel $workers = new WorkerModel(),
        private readonly WorkerLeaveModel $leaves = new WorkerLeaveModel(),
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly TradeModel $trades = new TradeModel(),
        private readonly WeekModel $weeks = new WeekModel(),
        private readonly ?LlmPlanner $llm = null,
        ?BaseConnection $db = null,
    ) {
        $this->db = $db ?? db_connect();
    }

    /**
     * Runs the planner for a week.
     *
     * @return array{batch: array, engine: string, fallback: ?string, trace: list<array>, proposals: list<array>}
     */
    public function run(int $weekId, int $userId, bool $live = false): array
    {
        $week = $this->weeks->find($weekId) ?? throw new InvalidArgumentException('Unknown week.');

        if (! $live) {
            $demo = $this->db->table('proposal_batches')
                ->where(['week_id' => $weekId, 'engine' => 'demo'])
                ->orderBy('id', 'DESC')->get(1)->getRowArray();

            if ($demo !== null) {
                $start = microtime(true);
                $this->gaps->forWeek($weekId);

                return $this->withCards($demo, [self::step('get_deployment_gaps', ['week' => $week['code']], $start)]);
            }
        }

        $fallback = null;

        if ($this->llm !== null || LlmPlanner::configured()) {
            try {
                $plan = ($this->llm ?? new LlmPlanner())->plan($week);

                return $this->withCards($this->persist($week, $userId, 'llm', $plan['proposals'], $plan['trace'], null), $plan['trace']);
            } catch (Throwable $e) {
                $fallback = 'LLM planner failed: ' . mb_substr($e->getMessage(), 0, 200);
                log_message('warning', '[suggestions] ' . $fallback);
            }
        } else {
            $fallback = 'ANTHROPIC_API_KEY is not set';
        }

        [$planned, $trace] = $this->planRules($week);

        return $this->withCards($this->persist($week, $userId, 'rules', $planned, $trace, $fallback), $trace);
    }

    /** Validated cards for a stored batch, without re-running the planner. */
    public function show(int $batchId): array
    {
        $batch = $this->db->table('proposal_batches')->where('id', $batchId)->get()->getRowArray();

        return $batch === null ? [] : $this->withCards($batch, json_decode($batch['trace'] ?? '[]', true) ?: []);
    }

    // ---------------------------------------------------------------------

    private function withCards(array $batch, array $trace): array
    {
        $start = microtime(true);
        $cards = $this->cards((int) $batch['id'], (int) $batch['week_id']);
        $trace[] = self::step('validate_proposals', ['count' => count($cards)], $start);

        return [
            'batch'     => $batch,
            'engine'    => $batch['engine'],
            'fallback'  => $batch['note'] ?? null,
            'trace'     => $trace,
            'proposals' => $cards,
        ];
    }

    /** Proposals of a batch that have not been raised yet, each validated against live data. */
    private function cards(int $batchId, int $weekId): array
    {
        $week     = $this->weeks->find($weekId);
        $raised   = $this->transfers->raisedProposalIds();
        $projects = array_column($this->projects->findAll(), null, 'id');
        $trades   = array_column($this->trades->findAll(), 'name', 'id');
        $out      = [];

        foreach ($this->proposals->forBatch($batchId) as $p) {
            if (in_array((int) $p['id'], $raised, true)) {
                continue;
            }

            try {
                $result = $this->validator->validate($weekId, (int) $p['from_project_id'], (int) $p['to_project_id'], (int) $p['trade_id'], $p['worker_ids']);
            } catch (InvalidArgumentException) {
                continue;
            }

            $onLeave = $this->leaves->workerIdsOnLeave($p['worker_ids'], $week['start_date'], $week['end_date']);
            $workers = [];
            foreach ($this->workers->findWithTrade($p['worker_ids']) as $id => $w) {
                $workers[] = ['code' => $w['code'], 'name' => $w['name'], 'trade' => $w['trade_name'], 'on_leave' => in_array($id, $onLeave, true)];
            }

            $out[] = [
                'id'         => (int) $p['id'],
                'code'       => $p['code'],
                'from'       => $projects[$p['from_project_id']]['code'],
                'to'         => $projects[$p['to_project_id']]['code'],
                'from_name'  => $projects[$p['from_project_id']]['name'],
                'to_name'    => $projects[$p['to_project_id']]['name'],
                'trade'      => $trades[$p['trade_id']],
                'reason'     => $p['reason'],
                'workerIds'  => array_column($workers, 'code'),
                'workers'    => $workers,
                'approvable' => $result['approvable'],
                'checks'     => $result['checks'],
            ];
        }

        return $out;
    }

    /**
     * Rule-based planner: per trade, each short site (net of inbound) takes workers
     * from surplus sites nearest first, using only workers free that week.
     *
     * @return array{0: list<array>, 1: list<array>}
     */
    private function planRules(array $week): array
    {
        $trace = [];

        $start   = microtime(true);
        $gaps    = $this->gaps->forWeek((int) $week['id']);
        $inbound = $this->inboundMatrix();
        $trace[] = self::step('get_deployment_gaps', ['week' => $week['code']], $start);

        $names   = array_column($gaps['projects'], 'name', 'id');
        $planned = [];
        $taken   = [];
        $kmTime  = 0.0;
        $wkTime  = 0.0;

        foreach ($gaps['trades'] as $trade) {
            $tid     = (int) $trade['id'];
            $need    = [];
            $surplus = [];

            foreach ($gaps['projects'] as $p) {
                $pid   = (int) $p['id'];
                $delta = $gaps['cells'][$pid][$tid]['delta'];
                $short = -$delta - ($inbound[$pid][$tid] ?? 0);

                if ($short > 0) {
                    $need[$pid] = $short;
                } elseif ($delta > 0) {
                    $surplus[$pid] = $delta;
                }
            }

            arsort($need);

            foreach ($need as $toId => $stillNeeded) {
                $t0      = microtime(true);
                $sources = array_keys($surplus);
                usort($sources, fn ($a, $b) => $this->distance->km($a, $toId) <=> $this->distance->km($b, $toId));
                $kmTime += microtime(true) - $t0;

                foreach ($sources as $fromId) {
                    $n = min($stillNeeded, $surplus[$fromId]);
                    if ($n <= 0) {
                        continue;
                    }

                    $t0   = microtime(true);
                    $rows = $this->workers->available($fromId, $tid, $week['start_date'], $week['end_date'], $n, $taken);
                    $wkTime += microtime(true) - $t0;

                    if ($rows === []) {
                        continue;
                    }

                    $ids       = array_column($rows, 'id');
                    $n         = count($ids);
                    $taken     = array_merge($taken, $ids);
                    $km        = $this->distance->km($fromId, $toId);
                    $planned[] = [
                        'from'   => $fromId,
                        'to'     => $toId,
                        'trade'  => $tid,
                        'ids'    => $ids,
                        'reason' => sprintf(
                            '%s is %d %ss above plan for %s and %s is %d short. %s km apart.',
                            $names[$fromId], $surplus[$fromId], strtolower($trade['name']), $week['code'], $names[$toId], $stillNeeded,
                            rtrim(rtrim(number_format($km, 1, '.', ''), '0'), '.')
                        ),
                    ];

                    $surplus[$fromId] -= $n;
                    $stillNeeded      -= $n;

                    if ($stillNeeded <= 0) {
                        break;
                    }
                }
            }
        }

        $trace[] = ['tool' => 'get_available_workers', 'args' => ['week' => $week['code']], 'ms' => (int) round($wkTime * 1000)];
        $trace[] = ['tool' => 'get_site_distances', 'args' => ['projects' => array_values(array_column($gaps['projects'], 'code'))], 'ms' => (int) round($kmTime * 1000)];

        return [$planned, $trace];
    }

    /** Stores a batch with its proposals and returns the batch row. */
    private function persist(array $week, int $userId, string $engine, array $planned, array $trace, ?string $note): array
    {
        $this->db->transStart();
        $this->db->table('proposal_batches')->insert([
            'week_id'    => $week['id'],
            'engine'     => $engine,
            'trace'      => json_encode($trace),
            'note'       => $note,
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $batchId = (int) $this->db->insertID();

        foreach ($planned as $i => $p) {
            $this->proposals->insert([
                'batch_id'        => $batchId,
                'code'            => 'P' . ($i + 1),
                'from_project_id' => $p['from'],
                'to_project_id'   => $p['to'],
                'trade_id'        => $p['trade'],
                'reason'          => $p['reason'],
            ]);
            $proposalId = (int) $this->proposals->getInsertID();
            $this->db->table('proposal_workers')->insertBatch(
                array_map(static fn ($id) => ['proposal_id' => $proposalId, 'worker_id' => $id], $p['ids'])
            );
        }
        $this->db->transComplete();

        return $this->db->table('proposal_batches')->where('id', $batchId)->get()->getRowArray();
    }

    /** [to_project_id][trade_id] => workers already held for it in open transfers. */
    private function inboundMatrix(): array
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

    private static function step(string $tool, array $args, float $start): array
    {
        return ['tool' => $tool, 'args' => $args, 'ms' => (int) round((microtime(true) - $start) * 1000)];
    }
}
