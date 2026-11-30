<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One run of "Suggest transfers": which engine ran and its tool-call trace.
 */
class CreateProposalBatchesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'week_id'    => ['type' => 'INT', 'unsigned' => true],
            'engine'     => ['type' => 'ENUM', 'constraint' => ['demo', 'rules', 'llm'], 'default' => 'rules'],
            'trace'      => ['type' => 'TEXT', 'null' => true, 'comment' => 'JSON list of {tool, args, ms}'],
            'created_by' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('week_id');
        $this->forge->addForeignKey('week_id', 'weeks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('proposal_batches', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('proposal_batches', true);
    }
}
