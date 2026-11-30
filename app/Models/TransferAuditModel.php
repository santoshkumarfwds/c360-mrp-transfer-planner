<?php

namespace App\Models;

use CodeIgniter\Model;

class TransferAuditModel extends Model
{
    protected $table          = 'transfer_audits';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $allowedFields  = ['transfer_id', 'user_id', 'acted_as', 'action', 'from_status', 'to_status', 'note'];
    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = '';

    /** Ordered history of one transfer, with the acting user's name. */
    public function forTransfer(int $transferId): array
    {
        return $this->select('transfer_audits.*, users.name AS user_name')
            ->join('users', 'users.id = transfer_audits.user_id', 'left')
            ->where('transfer_id', $transferId)
            ->orderBy('transfer_audits.created_at')->orderBy('transfer_audits.id')
            ->findAll();
    }
}
