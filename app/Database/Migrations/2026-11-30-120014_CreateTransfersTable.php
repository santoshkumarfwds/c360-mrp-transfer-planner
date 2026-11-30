<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTransfersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'code'            => ['type' => 'VARCHAR', 'constraint' => 20, 'comment' => 'e.g. TR-2026-0042'],
            'proposal_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'week_id'         => ['type' => 'INT', 'unsigned' => true],
            'from_project_id' => ['type' => 'INT', 'unsigned' => true],
            'to_project_id'   => ['type' => 'INT', 'unsigned' => true],
            'trade_id'        => ['type' => 'INT', 'unsigned' => true],
            'status'          => [
                'type'       => 'ENUM',
                'constraint' => ['Awaiting sending PM', 'Awaiting receiving PM', 'Completed', 'Rejected'],
                'default'    => 'Awaiting sending PM',
            ],
            'reject_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_by'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'completed_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('code');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('proposal_id', 'proposals', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('week_id', 'weeks', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('from_project_id', 'projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('to_project_id', 'projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('trade_id', 'trades', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('transfers', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('transfers', true);
    }
}
