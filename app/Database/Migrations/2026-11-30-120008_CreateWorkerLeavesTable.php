<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWorkerLeavesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'worker_id'  => ['type' => 'INT', 'unsigned' => true],
            'type'       => ['type' => 'ENUM', 'constraint' => ['leave', 'medical'], 'default' => 'leave'],
            'start_date' => ['type' => 'DATE'],
            'end_date'   => ['type' => 'DATE'],
            'status'     => ['type' => 'ENUM', 'constraint' => ['approved', 'pending', 'rejected'], 'default' => 'approved'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['worker_id', 'start_date', 'end_date']);
        $this->forge->addForeignKey('worker_id', 'workers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('worker_leaves', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('worker_leaves', true);
    }
}
