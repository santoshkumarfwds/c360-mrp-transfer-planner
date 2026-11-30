<?php

namespace App\Commands;

use App\Models\WeekModel;
use App\Services\GapService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Prints the deployment-gap matrix and KPIs for a week.
 *   php spark mrp:gaps 2026-W49
 */
class MrpGaps extends BaseCommand
{
    protected $group       = 'MRP';
    protected $name        = 'mrp:gaps';
    protected $description = 'Show deployed / required per project and trade for a week.';
    protected $usage       = 'mrp:gaps [week code]';

    public function run(array $params)
    {
        $weeks = new WeekModel();
        $week  = isset($params[0]) ? $weeks->findByCode($params[0]) : $weeks->current();

        if ($week === null) {
            CLI::error('Unknown week.');

            return EXIT_ERROR;
        }

        $g    = (new GapService())->forWeek((int) $week['id']);
        $rows = [];

        foreach ($g['trades'] as $t) {
            $row = [$t['name']];
            foreach ($g['projects'] as $p) {
                $c     = $g['cells'][$p['id']][$t['id']];
                $sign  = $c['delta'] > 0 ? '+' : '';
                $row[] = "{$c['deployed']} / {$c['required']}  ({$sign}{$c['delta']})";
            }
            $rows[] = $row;
        }

        CLI::write($week['label'], 'yellow');
        CLI::table($rows, array_merge(['Trade'], array_column($g['projects'], 'code')));
        $k = $g['kpis'];
        CLI::write("Short: {$k['short']}   Above plan: {$k['over']}   Awaiting approval: {$k['awaiting']}   Workers held: {$k['held']}");

        return EXIT_SUCCESS;
    }
}
