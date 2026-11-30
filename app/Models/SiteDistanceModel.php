<?php

namespace App\Models;

use CodeIgniter\Model;

class SiteDistanceModel extends Model
{
    protected $table         = 'site_distances';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['project_a_id', 'project_b_id', 'km'];
    protected $useTimestamps = true;

    /** Distance between two projects in either direction, or null if not recorded. */
    public function km(int $a, int $b): ?float
    {
        $row = $this->groupStart()
                ->where('project_a_id', $a)->where('project_b_id', $b)
            ->groupEnd()
            ->orGroupStart()
                ->where('project_a_id', $b)->where('project_b_id', $a)
            ->groupEnd()
            ->first();

        return $row === null ? null : (float) $row['km'];
    }
}
