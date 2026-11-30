<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Exceptions\WorkflowException;
use App\Models\WeekModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * JSON helpers shared by the API controllers.
 * Errors follow the contract: {"error": CODE, "message": "...", ...details}.
 */
abstract class ApiController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    /** Session user in the shape the services expect. */
    protected function actor(): array
    {
        $u = $this->currentUser();

        return ['id' => (int) $u['id'], 'name' => $u['name'], 'role' => $u['role']];
    }

    /** Week from ?week=2026-W49 (or POST week), else the current week. */
    protected function week(): ?array
    {
        $code  = (string) ($this->request->getGetPost('week') ?? '');
        $weeks = new WeekModel();

        return $code !== '' ? $weeks->findByCode($code) : $weeks->current();
    }

    protected function error(int $status, string $code, string $message, array $details = []): ResponseInterface
    {
        return $this->response->setStatusCode($status)
            ->setJSON(['error' => $code, 'message' => $message] + $details);
    }

    protected function fromException(WorkflowException $e): ResponseInterface
    {
        return $this->error($e->status, $e->errorCode, $e->getMessage(), $e->details);
    }
}
