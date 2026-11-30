<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Deployed headcount is derived here: active workers by current project and trade.
 */
class WorkerModel extends Model
{
    protected $table         = 'workers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['code', 'name', 'trade_id', 'project_id', 'status'];
    protected $useTimestamps = true;

    public function deployedCount(int $projectId, int $tradeId): int
    {
        return $this->where(['project_id' => $projectId, 'trade_id' => $tradeId, 'status' => 'active'])
            ->countAllResults();
    }

    /** [project_id][trade_id] => deployed. */
    public function deployedMatrix(): array
    {
        $rows = $this->select('project_id, trade_id, COUNT(*) AS deployed')
            ->where('status', 'active')->where('project_id IS NOT NULL')
            ->groupBy(['project_id', 'trade_id'])
            ->findAll();

        $matrix = [];
        foreach ($rows as $r) {
            $matrix[(int) $r['project_id']][(int) $r['trade_id']] = (int) $r['deployed'];
        }

        return $matrix;
    }

    /** Workers with their trade name, keyed by id, in the given order. */
    public function findWithTrade(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->select('workers.*, trades.name AS trade_name')
            ->join('trades', 'trades.id = workers.trade_id')
            ->whereIn('workers.id', $ids)
            ->findAll();

        $byId = array_column($rows, null, 'id');
        $out  = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[(int) $id] = $byId[$id];
            }
        }

        return $out;
    }

    /**
     * Active workers of a site and trade who are free in [start, end]:
     * not held by an open transfer and not on approved leave or medical.
     *
     * @return list<array{id: int, code: string, name: string}>
     */
    public function available(int $projectId, int $tradeId, string $start, string $end, int $limit, array $excludeIds = []): array
    {
        $s = $this->db->escape($start);
        $e = $this->db->escape($end);

        $q = $this->select('id, code, name')
            ->where(['project_id' => $projectId, 'trade_id' => $tradeId, 'status' => 'active'])
            ->where('id NOT IN (SELECT active_worker_id FROM transfer_workers WHERE active_worker_id IS NOT NULL)', null, false)
            ->where("id NOT IN (SELECT worker_id FROM worker_leaves WHERE status = 'approved' AND start_date <= {$e} AND end_date >= {$s})", null, false)
            ->orderBy('code')
            ->limit(max(0, $limit));

        if ($excludeIds !== []) {
            $q->whereNotIn('id', $excludeIds);
        }

        return array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name']],
            $q->findAll()
        );
    }

    /** Moves workers to a new project (used when a transfer completes). */
    public function moveTo(array $ids, int $projectId): void
    {
        if ($ids !== []) {
            $this->builder()->whereIn('id', $ids)->update(['project_id' => $projectId, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }
}
