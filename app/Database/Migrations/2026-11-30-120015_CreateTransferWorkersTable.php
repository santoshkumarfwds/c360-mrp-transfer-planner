<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Workers held by a transfer.
 *
 * Double-allocation guard: MySQL has no partial unique index, so
 * active_worker_id holds the worker_id while the transfer is open and is set
 * to NULL when it completes or is rejected. The unique key on it allows many
 * NULLs but only one open hold per worker.
 */
class CreateTransferWorkersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'transfer_id'      => ['type' => 'INT', 'unsigned' => true],
            'worker_id'        => ['type' => 'INT', 'unsigned' => true],
            'active_worker_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'released_at'      => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['transfer_id', 'worker_id']);
        $this->forge->addUniqueKey('active_worker_id');
        $this->forge->addKey('worker_id');
        $this->forge->addForeignKey('transfer_id', 'transfers', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('worker_id', 'workers', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('transfer_workers', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('transfer_workers', true);
    }
}
