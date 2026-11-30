<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Why a batch used the rule-based fallback (e.g. "ANTHROPIC_API_KEY is not set"). */
class AddNoteToProposalBatches extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('proposal_batches', [
            'note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'trace'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('proposal_batches', 'note');
    }
}
