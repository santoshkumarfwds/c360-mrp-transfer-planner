<?php

namespace App\Models;

use CodeIgniter\Model;

class ProjectManagerModel extends Model
{
    protected $table          = 'project_managers';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['project_id', 'user_id'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = '';

    public function isManager(int $userId, int $projectId): bool
    {
        return $this->where('user_id', $userId)->where('project_id', $projectId)->countAllResults() > 0;
    }
}
