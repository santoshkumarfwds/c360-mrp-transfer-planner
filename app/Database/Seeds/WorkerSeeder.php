<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Places active workers so that the count per project and trade equals the
 * prototype's week-49 "deployed" figure. Workers named in the demo proposals
 * get their exact numbers; the rest are numbered from FILLER_START.
 */
class WorkerSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $projects = array_column($this->db->table('projects')->select('id, code')->get()->getResultArray(), 'id', 'code');
        $trades   = array_column($this->db->table('trades')->select('id, name')->get()->getResultArray(), 'id', 'name');

        // Reserved worker numbers per "project|trade".
        $reserved = [];
        foreach (MrpSeedData::RESERVED_WORKERS as [$projectCode, $tradeName, $first, $count]) {
            $key = $projectCode . '|' . $tradeName;
            $reserved[$key] = array_merge($reserved[$key] ?? [], range($first, $first + $count - 1));
        }

        $filler = MrpSeedData::FILLER_START;
        $rows   = [];

        foreach (MrpSeedData::PLAN_W49 as $projectCode => $cells) {
            foreach (MrpSeedData::TRADES as $i => $tradeName) {
                $deployed = $cells[$i][1];
                $numbers  = $reserved[$projectCode . '|' . $tradeName] ?? [];

                while (count($numbers) < $deployed) {
                    $numbers[] = $filler++;
                }

                foreach ($numbers as $n) {
                    $rows[] = [
                        'code'       => MrpSeedData::workerCode($n),
                        'name'       => MrpSeedData::workerName($n),
                        'trade_id'   => $trades[$tradeName],
                        'project_id' => $projects[$projectCode],
                        'status'     => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        // Inactive workers spread across projects and trades.
        $projectIds = array_values($projects);
        $tradeIds   = array_values($trades);
        for ($i = 0; $i < MrpSeedData::INACTIVE_COUNT; $i++) {
            $n      = MrpSeedData::INACTIVE_START + $i;
            $rows[] = [
                'code'       => MrpSeedData::workerCode($n),
                'name'       => MrpSeedData::workerName($n),
                'trade_id'   => $tradeIds[$i % count($tradeIds)],
                'project_id' => $projectIds[intdiv($i, count($tradeIds)) % count($projectIds)],
                'status'     => 'inactive',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->table('workers')->insertBatch($chunk);
        }
    }
}
