<?php

namespace App\Models;

use CodeIgniter\Model;

class WorkerLeaveModel extends Model
{
    protected $table         = 'worker_leaves';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['worker_id', 'type', 'start_date', 'end_date', 'status'];
    protected $useTimestamps = true;

    /**
     * Worker ids with approved leave or medical overlapping [start, end].
     *
     * @return list<int>
     */
    public function workerIdsOnLeave(array $workerIds, string $start, string $end): array
    {
        if ($workerIds === []) {
            return [];
        }

        $rows = $this->select('DISTINCT worker_id', false)
            ->whereIn('worker_id', $workerIds)
            ->where('status', 'approved')
            ->where('start_date <=', $end)
            ->where('end_date >=', $start)
            ->findAll();

        return array_map('intval', array_column($rows, 'worker_id'));
    }
}
