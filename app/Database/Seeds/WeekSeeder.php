<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class WeekSeeder extends Seeder
{
    public function run(): void
    {
        $now  = date('Y-m-d H:i:s');
        $rows = [];

        foreach (MrpSeedData::WEEKS as $code => [$start, $end, $label]) {
            $rows[] = ['code' => $code, 'start_date' => $start, 'end_date' => $end, 'label' => $label, 'created_at' => $now];
        }

        $this->db->table('weeks')->insertBatch($rows);
    }
}
