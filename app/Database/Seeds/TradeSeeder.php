<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class TradeSeeder extends Seeder
{
    public function run(): void
    {
        $now  = date('Y-m-d H:i:s');
        $rows = [];

        foreach (MrpSeedData::TRADES as $i => $name) {
            $rows[] = ['name' => $name, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now];
        }

        $this->db->table('trades')->insertBatch($rows);
    }
}
