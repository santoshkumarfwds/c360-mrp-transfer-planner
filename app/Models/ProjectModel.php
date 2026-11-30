<?php

namespace App\Models;

use CodeIgniter\Model;

class ProjectModel extends Model
{
    protected $table          = 'projects';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['code', 'name', 'location', 'latitude', 'longitude', 'is_active'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';

    public function findByCode(string $code): ?array
    {
        return $this->where('code', $code)->first();
    }

    /** Active projects in display order. */
    public function active(): array
    {
        return $this->where('is_active', 1)->orderBy('id')->findAll();
    }
}
