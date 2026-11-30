<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table         = 'users';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = ['employee_id', 'name', 'password_hash', 'role', 'is_active', 'last_login_at'];
    protected $useTimestamps = true;
    protected $hidden        = ['password_hash'];

    public function findActiveByEmployeeId(string $employeeId): ?array
    {
        return $this->where('employee_id', strtoupper(trim($employeeId)))->where('is_active', 1)->first();
    }

    /** Returns the user without the hash when the password matches, else null. */
    public function verifyCredentials(string $employeeId, string $password): ?array
    {
        $user = $this->findActiveByEmployeeId($employeeId);

        if ($user === null || ! password_verify($password, $user['password_hash'])) {
            return null;
        }

        $this->update($user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);
        unset($user['password_hash']);

        return $user;
    }
}
