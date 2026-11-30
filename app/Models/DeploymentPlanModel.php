<?php

namespace App\Models;

use CodeIgniter\Model;

class DeploymentPlanModel extends Model
{
    protected $table         = 'deployment_plans';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['project_id', 'trade_id', 'week_id', 'required'];
    protected $useTimestamps = true;

    /** Required headcount for one cell; 0 when there is no plan row. */
    public function requiredFor(int $weekId, int $projectId, int $tradeId): int
    {
        $row = $this->select('required')
            ->where(['week_id' => $weekId, 'project_id' => $projectId, 'trade_id' => $tradeId])
            ->first();

        return (int) ($row['required'] ?? 0);
    }

    /** [project_id][trade_id] => required, for a whole week. */
    public function requiredMatrix(int $weekId): array
    {
        $matrix = [];

        foreach ($this->select('project_id, trade_id, required')->where('week_id', $weekId)->findAll() as $r) {
            $matrix[(int) $r['project_id']][(int) $r['trade_id']] = (int) $r['required'];
        }

        return $matrix;
    }
}
