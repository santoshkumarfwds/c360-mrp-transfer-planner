<?php

namespace App\Services;

use App\Models\DeploymentPlanModel;
use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\TransferModel;
use App\Models\TransferWorkerModel;
use App\Models\WorkerModel;

/**
 * Deployed against required headcount per project and trade for a week,
 * plus the KPI strip on the gaps screen.
 */
class GapService
{
    public function __construct(
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly TradeModel $trades = new TradeModel(),
        private readonly DeploymentPlanModel $plans = new DeploymentPlanModel(),
        private readonly WorkerModel $workers = new WorkerModel(),
        private readonly TransferModel $transfers = new TransferModel(),
        private readonly TransferWorkerModel $holds = new TransferWorkerModel(),
    ) {
    }

    /**
     * @return array{
     *   projects: list<array>, trades: list<array>,
     *   cells: array<int, array<int, array{required: int, deployed: int, delta: int}>>,
     *   kpis: array{short: int, over: int, awaiting: int, held: int}
     * }
     */
    public function forWeek(int $weekId): array
    {
        $projects = $this->projects->active();
        $trades   = $this->trades->ordered();
        $required = $this->plans->requiredMatrix($weekId);
        $deployed = $this->workers->deployedMatrix();

        $cells = [];
        $short = 0;
        $over  = 0;

        foreach ($projects as $p) {
            $pid = (int) $p['id'];

            foreach ($trades as $t) {
                $tid = (int) $t['id'];
                $req = $required[$pid][$tid] ?? 0;
                $dep = $deployed[$pid][$tid] ?? 0;

                $cells[$pid][$tid] = self::cell($req, $dep);

                if ($dep < $req) {
                    $short += $req - $dep;
                } else {
                    $over += $dep - $req;
                }
            }
        }

        return [
            'projects' => $projects,
            'trades'   => $trades,
            'cells'    => $cells,
            'kpis'     => [
                'short'    => $short,
                'over'     => $over,
                'awaiting' => $this->transfers->countOpen(),
                'held'     => $this->holds->countHeld(),
            ],
        ];
    }

    /** delta = deployed - required. Negative is a shortfall, positive is surplus that could move. */
    public static function cell(int $required, int $deployed): array
    {
        return ['required' => $required, 'deployed' => $deployed, 'delta' => $deployed - $required];
    }
}
