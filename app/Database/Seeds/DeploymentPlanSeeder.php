<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Required headcount for weeks 49 and 50.
 */
class DeploymentPlanSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $projects = array_column($this->db->table('projects')->select('id, code')->get()->getResultArray(), 'id', 'code');
        $trades   = array_column($this->db->table('trades')->select('id, name')->get()->getResultArray(), 'id', 'name');
        $weeks    = array_column($this->db->table('weeks')->select('id, code')->get()->getResultArray(), 'id', 'code');

        $required = [
            '2026-W49' => array_map(static fn (array $cells) => array_column($cells, 0), MrpSeedData::PLAN_W49),
            '2026-W50' => MrpSeedData::REQUIRED_W50,
        ];

        $rows = [];

        foreach ($required as $weekCode => $byProject) {
            foreach ($byProject as $projectCode => $perTrade) {
                foreach (MrpSeedData::TRADES as $i => $tradeName) {
                    $rows[] = [
                        'project_id' => $projects[$projectCode],
                        'trade_id'   => $trades[$tradeName],
                        'week_id'    => $weeks[$weekCode],
                        'required'   => $perTrade[$i],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        $this->db->table('deployment_plans')->insertBatch($rows);
    }
}
