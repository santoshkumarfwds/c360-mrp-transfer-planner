<?php

namespace App\Models;

use CodeIgniter\Model;

class ProposalModel extends Model
{
    protected $table         = 'proposals';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['batch_id', 'code', 'from_project_id', 'to_project_id', 'trade_id', 'reason'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    /** Proposals of a batch, each with a 'worker_ids' list. */
    public function forBatch(int $batchId): array
    {
        $proposals = $this->where('batch_id', $batchId)->orderBy('id')->findAll();

        foreach ($proposals as &$p) {
            $p['worker_ids'] = $this->workerIds((int) $p['id']);
        }

        return $proposals;
    }

    /** @return list<int> */
    public function workerIds(int $proposalId): array
    {
        $rows = $this->db->table('proposal_workers')->select('worker_id')
            ->where('proposal_id', $proposalId)->orderBy('worker_id')
            ->get()->getResultArray();

        return array_map('intval', array_column($rows, 'worker_id'));
    }

    /** Latest batch for a week, or null. */
    public function latestBatch(int $weekId): ?array
    {
        return $this->db->table('proposal_batches')->where('week_id', $weekId)
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
    }
}
