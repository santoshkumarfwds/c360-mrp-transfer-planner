<?php

namespace App\Models;

use CodeIgniter\Model;

class TradeModel extends Model
{
    protected $table          = 'trades';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['name', 'sort_order'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';

    /** All trades in display order. */
    public function ordered(): array
    {
        return $this->orderBy('sort_order')->findAll();
    }
}
