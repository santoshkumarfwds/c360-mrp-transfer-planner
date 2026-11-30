<?php

namespace App\Commands;

use App\Models\ProjectModel;
use App\Models\ProposalModel;
use App\Models\TradeModel;
use App\Models\WeekModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Runs the validator over the latest proposal batch of a week, against live data.
 *   php spark mrp:validate 2026-W49
 */
class MrpValidate extends BaseCommand
{
    protected $group       = 'MRP';
    protected $name        = 'mrp:validate';
    protected $description = 'Validate the latest proposal batch for a week against live data.';
    protected $usage       = 'mrp:validate [week code, e.g. 2026-W49]';

    public function run(array $params)
    {
        $weeks = new WeekModel();
        $week  = isset($params[0]) ? $weeks->findByCode($params[0]) : $weeks->current();

        if ($week === null) {
            CLI::error('Unknown week.');

            return EXIT_ERROR;
        }

        $proposals = new ProposalModel();
        $batch     = $proposals->latestBatch((int) $week['id']);

        if ($batch === null) {
            CLI::write("No proposals for {$week['code']}.");

            return EXIT_SUCCESS;
        }

        $projects  = array_column((new ProjectModel())->findAll(), 'code', 'id');
        $trades    = array_column((new TradeModel())->findAll(), 'name', 'id');
        $validator = service('transferValidator');

        CLI::write("Week {$week['code']}, batch {$batch['id']} ({$batch['engine']})", 'yellow');

        foreach ($proposals->forBatch((int) $batch['id']) as $p) {
            $r = $validator->validate(
                (int) $week['id'],
                (int) $p['from_project_id'],
                (int) $p['to_project_id'],
                (int) $p['trade_id'],
                $p['worker_ids']
            );

            CLI::newLine();
            CLI::write(
                sprintf('%s  %d x %s  %s -> %s  ', $p['code'], count($p['worker_ids']), $trades[$p['trade_id']], $projects[$p['from_project_id']], $projects[$p['to_project_id']])
                . ($r['approvable'] ? CLI::color('CAN BE RAISED', 'green') : CLI::color('BLOCKED', 'red'))
            );

            foreach ($r['checks'] as $c) {
                $mark = ! $c['passed'] ? CLI::color('FAIL', 'red') : ($c['warn'] ? CLI::color('WARN', 'yellow') : CLI::color(' ok ', 'green'));
                CLI::write("  [{$mark}] {$c['rule']}: {$c['detail']}");
            }
        }

        return EXIT_SUCCESS;
    }
}
