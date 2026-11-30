<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class WorkerLeaveSeeder extends Seeder
{
    public function run(): void
    {
        $now     = date('Y-m-d H:i:s');
        $codes   = array_column(MrpSeedData::LEAVES, 0);
        $workers = array_column(
            $this->db->table('workers')->select('id, code')->whereIn('code', $codes)->get()->getResultArray(),
            'id',
            'code'
        );

        $rows = [];

        foreach (MrpSeedData::LEAVES as [$code, $type, $start, $end, $status]) {
            $rows[] = [
                'worker_id'  => $workers[$code],
                'type'       => $type,
                'start_date' => $start,
                'end_date'   => $end,
                'status'     => $status,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Extra leave on active filler workers (never on workers named in demo proposals,
        // which are numbered below FILLER_START). Alternates week 49 / week 50.
        $weeks  = array_values(MrpSeedData::WEEKS);
        $filler = $this->db->table('workers')->select('id')
            ->where('status', 'active')
            ->where('code >=', MrpSeedData::workerCode(MrpSeedData::FILLER_START))
            ->where('code <', MrpSeedData::workerCode(MrpSeedData::INACTIVE_START))
            ->orderBy('id')->get()->getResultArray();

        for ($i = 0, $added = 0; $i < count($filler) && $added < MrpSeedData::EXTRA_LEAVE_COUNT; $i += MrpSeedData::EXTRA_LEAVE_EVERY, $added++) {
            [$start, $end] = $weeks[$added % count($weeks)];
            $rows[] = [
                'worker_id'  => $filler[$i]['id'],
                'type'       => $added % 4 === 0 ? 'medical' : 'leave',
                'start_date' => $start,
                'end_date'   => $end,
                'status'     => 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->db->table('worker_leaves')->insertBatch($rows);
    }
}
