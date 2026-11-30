<?php

namespace App\Models;

use CodeIgniter\Model;

class WeekModel extends Model
{
    protected $table          = 'weeks';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['code', 'start_date', 'end_date', 'label'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = '';

    public function findByCode(string $code): ?array
    {
        return $this->where('code', $code)->first();
    }

    /** Week containing the given date (default today), else the latest week. */
    public function current(?string $date = null): ?array
    {
        $date ??= date('Y-m-d');

        return $this->where('start_date <=', $date)->where('end_date >=', $date)->first()
            ?? $this->orderBy('start_date', 'DESC')->first();
    }
}
