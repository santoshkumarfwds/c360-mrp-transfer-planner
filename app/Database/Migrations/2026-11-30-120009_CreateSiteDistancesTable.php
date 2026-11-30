<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One row per project pair. Look up either direction (A-B or B-A).
 */
class CreateSiteDistancesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'project_a_id' => ['type' => 'INT', 'unsigned' => true],
            'project_b_id' => ['type' => 'INT', 'unsigned' => true],
            'km'           => ['type' => 'DECIMAL', 'constraint' => '6,1'],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['project_a_id', 'project_b_id']);
        $this->forge->addForeignKey('project_a_id', 'projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('project_b_id', 'projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('site_distances', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('site_distances', true);
    }
}
