<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Append-only history of every transfer step.
 */
class CreateTransferAuditsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'transfer_id' => ['type' => 'INT', 'unsigned' => true],
            'user_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'acted_as'    => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true, 'comment' => 'planner, sending PM, receiving PM'],
            'action'      => ['type' => 'ENUM', 'constraint' => ['raised', 'approved', 'completed', 'rejected']],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'to_status'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'note'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'created_at'  => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['transfer_id', 'created_at']);
        $this->forge->addForeignKey('transfer_id', 'transfers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('transfer_audits', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('transfer_audits', true);
    }
}
