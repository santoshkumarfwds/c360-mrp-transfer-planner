<?php

namespace App\Models;

use CodeIgniter\Model;

class TransferModel extends Model
{
    public const AWAITING_SENDING   = 'Awaiting sending PM';
    public const AWAITING_RECEIVING = 'Awaiting receiving PM';
    public const COMPLETED          = 'Completed';
    public const REJECTED           = 'Rejected';
    public const OPEN_STATUSES      = [self::AWAITING_SENDING, self::AWAITING_RECEIVING];

    protected $table         = 'transfers';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'code', 'proposal_id', 'week_id', 'from_project_id', 'to_project_id', 'trade_id',
        'status', 'reject_reason', 'created_by', 'completed_at',
    ];
    protected $useTimestamps = true;

    public function findByCode(string $code): ?array
    {
        return $this->where('code', $code)->first();
    }

    /** List with project and trade names and a worker count; newest first. */
    public function listing(?string $filter = null): array
    {
        $q = $this->select('transfers.*, pf.name AS from_name, pt.name AS to_name, pf.code AS from_code, pt.code AS to_code,
                tr.name AS trade_name, cu.employee_id AS created_by_emp,
                (SELECT COUNT(*) FROM transfer_workers tw WHERE tw.transfer_id = transfers.id) AS worker_count')
            ->join('projects pf', 'pf.id = transfers.from_project_id')
            ->join('projects pt', 'pt.id = transfers.to_project_id')
            ->join('trades tr', 'tr.id = transfers.trade_id')
            ->join('users cu', 'cu.id = transfers.created_by', 'left')
            ->orderBy('transfers.id', 'DESC');

        if ($filter === 'open') {
            $q->whereIn('transfers.status', self::OPEN_STATUSES);
        } elseif ($filter !== null && $filter !== '') {
            $q->where('transfers.status', $filter);
        }

        return $q->findAll();
    }

    public function countOpen(): int
    {
        return $this->whereIn('status', self::OPEN_STATUSES)->countAllResults();
    }

    /** Proposal ids that already have a non-rejected transfer (hidden from suggestions). */
    public function raisedProposalIds(): array
    {
        $rows = $this->select('proposal_id')->where('proposal_id IS NOT NULL')
            ->where('status !=', self::REJECTED)->findAll();

        return array_map('intval', array_column($rows, 'proposal_id'));
    }
}
