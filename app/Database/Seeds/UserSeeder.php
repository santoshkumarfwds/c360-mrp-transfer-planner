<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Demo users (password demo123 for all) and the PM of each project.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $hash     = password_hash(MrpSeedData::DEMO_PASSWORD, PASSWORD_DEFAULT);
        $projects = array_column($this->db->table('projects')->select('id, code')->get()->getResultArray(), 'id', 'code');

        foreach (MrpSeedData::USERS as [$employeeId, $name, $role, $projectCode]) {
            $this->db->table('users')->insert([
                'employee_id'   => $employeeId,
                'name'          => $name,
                'password_hash' => $hash,
                'role'          => $role,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            if ($projectCode !== null) {
                $this->db->table('project_managers')->insert([
                    'project_id' => $projects[$projectCode],
                    'user_id'    => $this->db->insertID(),
                    'created_at' => $now,
                ]);
            }
        }
    }
}
