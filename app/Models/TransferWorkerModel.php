<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * A row is an open hold while active_worker_id is not NULL.
 */
class TransferWorkerModel extends Model
{
    protected $table         = 'transfer_workers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['transfer_id', 'worker_id', 'active_worker_id', 'released_at'];
    protected $useTimestamps = true;
    protected $updatedField  = '';

    /**
     * Which of these workers are held by an open transfer.
     *
     * @return array<int, string> worker_id => transfer code
     */
    public function heldBy(array $workerIds): array
    {
        if ($workerIds === []) {
            return [];
        }

        $rows = $this->select('transfer_workers.worker_id, transfers.code')
            ->join('transfers', 'transfers.id = transfer_workers.transfer_id')
            ->whereIn('transfer_workers.active_worker_id', $workerIds)
            ->findAll();

        return array_column($rows, 'code', 'worker_id');
    }

    /** Number of workers currently held across all open transfers. */
    public function countHeld(): int
    {
        return $this->where('active_worker_id IS NOT NULL')->countAllResults();
    }

    /** Workers already on their way to a project and trade in open transfers. */
    public function inboundCount(int $toProjectId, int $tradeId): int
    {
        return $this->join('transfers', 'transfers.id = transfer_workers.transfer_id')
            ->where('transfer_workers.active_worker_id IS NOT NULL')
            ->where('transfers.to_project_id', $toProjectId)
            ->where('transfers.trade_id', $tradeId)
            ->countAllResults();
    }

    /** Worker ids in a transfer. @return list<int> */
    public function workerIds(int $transferId): array
    {
        return array_map('intval', array_column(
            $this->select('worker_id')->where('transfer_id', $transferId)->findAll(),
            'worker_id'
        ));
    }

    /** Ends the holds of a transfer (on completion or rejection). */
    public function release(int $transferId): void
    {
        $this->builder()->where('transfer_id', $transferId)->where('active_worker_id IS NOT NULL')
            ->update(['active_worker_id' => null, 'released_at' => date('Y-m-d H:i:s')]);
    }
}
