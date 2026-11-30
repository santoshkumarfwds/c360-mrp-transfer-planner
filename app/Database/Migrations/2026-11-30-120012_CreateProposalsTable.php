<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateProposalsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'batch_id'        => ['type' => 'INT', 'unsigned' => true],
            'code'            => ['type' => 'VARCHAR', 'constraint' => 10, 'comment' => 'P1, P2 ... within the batch'],
            'from_project_id' => ['type' => 'INT', 'unsigned' => true],
            'to_project_id'   => ['type' => 'INT', 'unsigned' => true],
            'trade_id'        => ['type' => 'INT', 'unsigned' => true],
            'reason'          => ['type' => 'TEXT', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['batch_id', 'code']);
        $this->forge->addForeignKey('batch_id', 'proposal_batches', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('from_project_id', 'projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('to_project_id', 'projects', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('trade_id', 'trades', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('proposals', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('proposals', true);
    }
}
