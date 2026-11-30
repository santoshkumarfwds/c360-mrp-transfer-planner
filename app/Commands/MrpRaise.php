<?php

namespace App\Commands;

use App\Exceptions\WorkflowException;
use App\Models\ProjectModel;
use App\Models\TradeModel;
use App\Models\UserModel;
use App\Models\WeekModel;
use App\Models\WorkerModel;
use App\Services\TransferWorkflow;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Raises one transfer and prints one JSON line. Used by tests/race/race.ps1
 * to fire many raises in parallel.
 *   php spark mrp:raise 2026-W49 HTL2 ELW Mason W-10210,W-10211 --as SC10482
 */
class MrpRaise extends BaseCommand
{
    protected $group       = 'MRP';
    protected $name        = 'mrp:raise';
    protected $description = 'Raise a transfer from the command line (prints JSON).';
    protected $usage       = 'mrp:raise <week> <from> <to> <trade> <worker codes, comma separated> [--as EMPLOYEE_ID]';

    public function run(array $params)
    {
        [$weekCode, $from, $to, $trade, $codes] = array_pad($params, 5, null);
        $asId = CLI::getOption('as') ?? 'SC10482';

        $user    = (new UserModel())->findActiveByEmployeeId($asId);
        $week    = (new WeekModel())->findByCode((string) $weekCode);
        $pFrom   = (new ProjectModel())->findByCode((string) $from);
        $pTo     = (new ProjectModel())->findByCode((string) $to);
        $tradeRw = (new TradeModel())->where('name', (string) $trade)->first();
        $ids     = array_column(
            (new WorkerModel())->select('id')->whereIn('code', explode(',', (string) $codes))->findAll(),
            'id'
        );

        if (! $user || ! $week || ! $pFrom || ! $pTo || ! $tradeRw) {
            CLI::write(json_encode(['ok' => false, 'error' => 'BAD_ARGS']));

            return EXIT_USER_INPUT;
        }

        try {
            $t = (new TransferWorkflow())->raise(
                ['id' => (int) $user['id'], 'name' => $user['name'], 'role' => $user['role']],
                (int) $week['id'], (int) $pFrom['id'], (int) $pTo['id'], (int) $tradeRw['id'], $ids
            );
            CLI::write(json_encode(['ok' => true, 'status' => 201, 'code' => $t['code']]));

            return EXIT_SUCCESS;
        } catch (WorkflowException $e) {
            CLI::write(json_encode(['ok' => false, 'status' => $e->status, 'error' => $e->errorCode] + $e->details));

            return EXIT_ERROR;
        }
    }
}
