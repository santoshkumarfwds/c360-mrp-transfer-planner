<?php

namespace App\Models;

use CodeIgniter\Model;

class ProposalBatchModel extends Model
{
    protected $table          = 'proposal_batches';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['week_id', 'engine', 'trace', 'created_by'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = '';
}
