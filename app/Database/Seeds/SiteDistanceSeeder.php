<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SiteDistanceSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $projects = array_column($this->db->table('projects')->select('id, code')->get()->getResultArray(), 'id', 'code');
        $rows     = [];

        foreach (MrpSeedData::DISTANCES as [$a, $b, $km]) {
            $rows[] = [
                'project_a_id' => $projects[$a],
                'project_b_id' => $projects[$b],
                'km'           => $km,
                'created_at'   => $now,
                'updated_at'   => $now,
            ];
        }

        $this->db->table('site_distances')->insertBatch($rows);
    }
}
