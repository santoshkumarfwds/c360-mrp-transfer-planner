<?php

namespace App\Models;

use CodeIgniter\Model;

class ProposalWorkerModel extends Model
{
    protected $table          = 'proposal_workers';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['proposal_id', 'worker_id'];
    protected $useTimestamps  = false;
    protected $createdField   = '';
    protected $updatedField   = '';
}
