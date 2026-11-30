<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business-rule refusal with the HTTP status and error code from the API contract.
 * Controllers turn it into {"error": code, "message": ..., ...details} with that status.
 */
class WorkflowException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function validationFailed(array $checks): self
    {
        return new self(422, 'VALIDATION_FAILED', 'This transfer no longer passes the validator.', ['checks' => $checks]);
    }

    /** @param list<string> $workerCodes */
    public static function workersLocked(array $workerCodes, array $checks = []): self
    {
        $details = ['workerIds' => array_values($workerCodes)];
        if ($checks !== []) {
            $details['checks'] = $checks;
        }

        return new self(409, 'WORKERS_LOCKED', 'One or more workers are held by another transfer.', $details);
    }

    public static function invalidState(string $status, string $action): self
    {
        return new self(409, 'INVALID_STATE', "Cannot {$action} a transfer that is {$status}.", ['status' => $status]);
    }

    public static function wrongApprover(string $message): self
    {
        return new self(403, 'WRONG_APPROVER', $message);
    }

    public static function forbidden(string $message): self
    {
        return new self(403, 'FORBIDDEN', $message);
    }

    public static function notFound(string $what): self
    {
        return new self(404, 'NOT_FOUND', "{$what} not found.");
    }

    public static function invalidInput(string $message): self
    {
        return new self(422, 'INVALID_INPUT', $message);
    }
}
