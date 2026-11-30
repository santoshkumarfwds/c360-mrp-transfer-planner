<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $now  = date('Y-m-d H:i:s');
        $rows = [];

        foreach (MrpSeedData::SETTINGS as $key => [$value, $description]) {
            $rows[] = ['key' => $key, 'value' => $value, 'description' => $description, 'updated_at' => $now];
        }

        $this->db->table('settings')->insertBatch($rows);
    }
}
