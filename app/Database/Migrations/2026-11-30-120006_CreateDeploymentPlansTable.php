<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Required headcount per project, trade and week.
 * Deployed headcount is not stored: it is counted from active workers.
 */
class CreateDeploymentPlansTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'project_id' => ['type' => 'INT', 'unsigned' => true],
            'trade_id'   => ['type' => 'INT', 'unsigned' => true],
            'week_id'    => ['type' => 'INT', 'unsigned' => true],
            'required'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['project_id', 'trade_id', 'week_id']);
        $this->forge->addKey('week_id');
        $this->forge->addForeignKey('project_id', 'projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('trade_id', 'trades', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('week_id', 'weeks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('deployment_plans', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('deployment_plans', true);
    }
}
