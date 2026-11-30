<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $now  = date('Y-m-d H:i:s');
        $rows = [];

        foreach (MrpSeedData::PROJECTS as $code => [$name, $location]) {
            $rows[] = [
                'code'       => $code,
                'name'       => $name,
                'location'   => $location,
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->db->table('projects')->insertBatch($rows);
    }
}
