<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * The prototype's six fixed proposals, stored as a "demo" batch for week 49.
 */
class DemoProposalSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $projects = array_column($this->db->table('projects')->select('id, code')->get()->getResultArray(), 'id', 'code');
        $trades   = array_column($this->db->table('trades')->select('id, name')->get()->getResultArray(), 'id', 'name');
        $week     = $this->db->table('weeks')->where('code', '2026-W49')->get()->getRowArray();
        $planner  = $this->db->table('users')->where('employee_id', 'SC10482')->get()->getRowArray();

        $this->db->table('proposal_batches')->insert([
            'week_id'    => $week['id'],
            'engine'     => 'demo',
            'trace'      => null,
            'created_by' => $planner['id'] ?? null,
            'created_at' => $now,
        ]);
        $batchId = $this->db->insertID();

        foreach (MrpSeedData::PROPOSALS as [$code, $from, $to, $tradeName, $first, $count, $reason]) {
            $this->db->table('proposals')->insert([
                'batch_id'        => $batchId,
                'code'            => $code,
                'from_project_id' => $projects[$from],
                'to_project_id'   => $projects[$to],
                'trade_id'        => $trades[$tradeName],
                'reason'          => $reason,
                'created_at'      => $now,
            ]);
            $proposalId = $this->db->insertID();

            $codes     = array_map([MrpSeedData::class, 'workerCode'], range($first, $first + $count - 1));
            $workerIds = array_column(
                $this->db->table('workers')->select('id')->whereIn('code', $codes)->get()->getResultArray(),
                'id'
            );

            $this->db->table('proposal_workers')->insertBatch(
                array_map(static fn ($id) => ['proposal_id' => $proposalId, 'worker_id' => $id], $workerIds)
            );
        }
    }
}
