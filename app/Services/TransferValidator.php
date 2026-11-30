<?php

namespace App\Services;

use App\Models\DeploymentPlanModel;
use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\TransferWorkerModel;
use App\Models\WeekModel;
use App\Models\WorkerLeaveModel;
use App\Models\WorkerModel;
use InvalidArgumentException;

/**
 * Deterministic transfer validator: the six rules from the prototype.
 *
 * validate() reads live data and builds a "facts" array; evaluate() applies the
 * rules to those facts and touches nothing else, so it can be unit tested.
 * Run it for every suggestion and again at raise time (data may have changed).
 */
class TransferValidator
{
    public const SOURCE_KEEPS_PLAN     = 'SOURCE_KEEPS_PLAN';
    public const TARGET_NOT_OVERFILLED = 'TARGET_NOT_OVERFILLED';
    public const TRADE_MATCH           = 'TRADE_MATCH';
    public const WORKER_AVAILABLE      = 'WORKER_AVAILABLE';
    public const NOT_IN_OPEN_TRANSFER  = 'NOT_IN_OPEN_TRANSFER';
    public const DISTANCE_GUIDELINE    = 'DISTANCE_GUIDELINE';

    public function __construct(
        private readonly WeekModel $weeks = new WeekModel(),
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly TradeModel $trades = new TradeModel(),
        private readonly DeploymentPlanModel $plans = new DeploymentPlanModel(),
        private readonly WorkerModel $workers = new WorkerModel(),
        private readonly WorkerLeaveModel $leaves = new WorkerLeaveModel(),
        private readonly TransferWorkerModel $holds = new TransferWorkerModel(),
        private readonly DistanceService $distance = new DistanceService(),
    ) {
    }

    /**
     * @param list<int> $workerIds
     *
     * @return array{approvable: bool, checks: list<array{rule: string, label: string, passed: bool, warn: bool, detail: string}>}
     *
     * @throws InvalidArgumentException when the request itself is malformed
     */
    public function validate(int $weekId, int $fromProjectId, int $toProjectId, int $tradeId, array $workerIds): array
    {
        return self::evaluate($this->facts($weekId, $fromProjectId, $toProjectId, $tradeId, $workerIds));
    }

    /** Loads everything the rules need. Public so callers can log or inspect it. */
    public function facts(int $weekId, int $fromProjectId, int $toProjectId, int $tradeId, array $workerIds): array
    {
        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));

        if ($workerIds === []) {
            throw new InvalidArgumentException('At least one worker is required.');
        }
        if ($fromProjectId === $toProjectId) {
            throw new InvalidArgumentException('Source and destination must be different projects.');
        }

        $week  = $this->weeks->find($weekId) ?? throw new InvalidArgumentException('Unknown week.');
        $from  = $this->projects->find($fromProjectId) ?? throw new InvalidArgumentException('Unknown source project.');
        $to    = $this->projects->find($toProjectId) ?? throw new InvalidArgumentException('Unknown destination project.');
        $trade = $this->trades->find($tradeId) ?? throw new InvalidArgumentException('Unknown trade.');

        $workers = $this->workers->findWithTrade($workerIds);
        $missing = array_diff($workerIds, array_keys($workers));
        if ($missing !== []) {
            throw new InvalidArgumentException('Unknown worker ids: ' . implode(', ', $missing));
        }

        $codeOf = static fn (int $id): string => $workers[$id]['code'];

        $held = [];
        foreach ($this->holds->heldBy($workerIds) as $workerId => $transferCode) {
            $held[$codeOf((int) $workerId)] = $transferCode;
        }

        return [
            'source' => [
                'name'     => $from['name'],
                'required' => $this->plans->requiredFor($weekId, $fromProjectId, $tradeId),
                'deployed' => $this->workers->deployedCount($fromProjectId, $tradeId),
            ],
            'target' => [
                'name'     => $to['name'],
                'required' => $this->plans->requiredFor($weekId, $toProjectId, $tradeId),
                'deployed' => $this->workers->deployedCount($toProjectId, $tradeId),
                'inbound'  => $this->holds->inboundCount($toProjectId, $tradeId),
            ],
            'trade'   => $trade['name'],
            'workers' => array_values(array_map(
                static fn (array $w): array => ['code' => $w['code'], 'trade' => $w['trade_name']],
                $workers
            )),
            'on_leave'  => array_map($codeOf, $this->leaves->workerIdsOnLeave($workerIds, $week['start_date'], $week['end_date'])),
            'held'      => $held,
            'km'        => $this->distance->km($fromProjectId, $toProjectId),
            'threshold' => $this->distance->thresholdKm(),
        ];
    }

    /**
     * Applies the six rules to plain facts. No database access.
     *
     * Facts shape:
     *   source:   {name, required, deployed}
     *   target:   {name, required, deployed, inbound}   inbound = workers already held for it
     *   trade:    string
     *   workers:  list of {code, trade}
     *   on_leave: list of worker codes
     *   held:     worker code => open transfer code
     *   km, threshold: float
     */
    public static function evaluate(array $f): array
    {
        $n      = count($f['workers']);
        $checks = [];

        // 1. Source stays at or above plan.
        $s     = $f['source'];
        $left  = $s['deployed'] - $n;
        $keeps = $left >= $s['required'];
        $checks[] = self::check(
            self::SOURCE_KEEPS_PLAN,
            'Source stays at or above plan',
            $keeps,
            $keeps
                ? "{$s['name']} keeps {$left} of {$s['required']} required"
                : "{$s['name']} would drop to {$left} against {$s['required']} required (" . ($s['required'] - $left) . ' short)'
        );

        // 2. Destination is not overfilled. Workers already on their way count as filled.
        $t       = $f['target'];
        $inbound = (int) ($t['inbound'] ?? 0);
        $need    = max(0, $t['required'] - $t['deployed'] - $inbound);
        $fits    = $need >= $n;
        $onWay   = $inbound > 0 ? " ({$inbound} already on the way)" : '';
        $checks[] = self::check(
            self::TARGET_NOT_OVERFILLED,
            'Destination is not overfilled',
            $fits,
            $fits
                ? "{$t['name']} is {$need} short{$onWay}; {$n} requested"
                : "{$t['name']} only needs {$need}{$onWay}; {$n} requested"
        );

        // 3. Every worker holds the trade.
        $wrong = array_values(array_filter($f['workers'], static fn (array $w): bool => $w['trade'] !== $f['trade']));
        $checks[] = self::check(
            self::TRADE_MATCH,
            'Every worker holds the trade',
            $wrong === [],
            $wrong === []
                ? "{$n} of {$n} are " . strtolower($f['trade']) . 's'
                : implode(', ', array_map(static fn (array $w): string => "{$w['code']} is a {$w['trade']}", $wrong))
        );

        // 4. Workers are available this week.
        $leave = array_values($f['on_leave']);
        $checks[] = self::check(
            self::WORKER_AVAILABLE,
            'Workers are available this week',
            $leave === [],
            $leave === [] ? 'No leave or medical holds' : implode(', ', $leave) . ' on approved leave'
        );

        // 5. Workers are not in another open transfer.
        $held = $f['held'];
        $checks[] = self::check(
            self::NOT_IN_OPEN_TRANSFER,
            'Workers are not in another open transfer',
            $held === [],
            $held === [] ? 'No open allocations' : count($held) . ' already in ' . implode(', ', array_unique(array_values($held)))
        );

        // 6. Travel distance: warning only, never blocks.
        $km   = (float) $f['km'];
        $far  = $km > (float) $f['threshold'];
        $kmTx = rtrim(rtrim(number_format($km, 1, '.', ''), '0'), '.');
        $checks[] = self::check(
            self::DISTANCE_GUIDELINE,
            'Travel distance within ' . rtrim(rtrim(number_format((float) $f['threshold'], 1, '.', ''), '0'), '.') . ' km',
            true,
            $kmTx . ' km' . ($far ? ', needs a transport arrangement' : ''),
            $far
        );

        return [
            'approvable' => ! in_array(false, array_column($checks, 'passed'), true),
            'checks'     => $checks,
        ];
    }

    private static function check(string $rule, string $label, bool $passed, string $detail, bool $warn = false): array
    {
        return ['rule' => $rule, 'label' => $label, 'passed' => $passed, 'warn' => $warn, 'detail' => $detail];
    }
}
