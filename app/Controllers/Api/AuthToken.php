<?php

namespace App\Controllers\Api;

use App\Libraries\AuthContext;
use App\Models\ProjectManagerModel;
use App\Models\UserModel;
use App\Libraries\LoginThrottle;

class AuthToken extends ApiController
{
    /**
     * POST api/auth/login  {employee_id, password}
     * Returns a JWT with roles planner | project_manager | admin.
     */
    public function login()
    {
        $data = $this->request->getJSON(true) ?: $this->request->getPost();

        if (! $this->validateData($data ?? [], [
            'employee_id' => 'required|alpha_numeric|max_length[20]',
            'password'    => 'required|max_length[100]',
        ])) {
            return $this->error(422, 'INVALID_INPUT', implode(' ', $this->validator->getErrors()));
        }

        // 5 failed attempts a minute per IP; successful logins are not counted.
        $ip = $this->request->getIPAddress();
        if (LoginThrottle::tooMany('api', $ip)) {
            return $this->error(429, 'TOO_MANY_ATTEMPTS', 'Too many failed attempts. Wait a minute and try again.');
        }

        $user = (new UserModel())->verifyCredentials((string) $data['employee_id'], (string) $data['password']);
        if ($user === null) {
            LoginThrottle::fail('api', $ip);

            return $this->error(401, 'UNAUTHENTICATED', 'Employee ID or password is incorrect.');
        }

        $claims = [
            'id'          => (int) $user['id'],
            'employee_id' => $user['employee_id'],
            'name'        => $user['name'],
            'role'        => $user['role'],
            'projects'    => array_map('intval', array_column(
                (new ProjectManagerModel())->select('project_id')->where('user_id', $user['id'])->findAll(),
                'project_id'
            )),
        ];

        return $this->respond([
            'token'     => AuthContext::issue($claims),
            'tokenType' => 'Bearer',
            'expiresIn' => AuthContext::ttl(),
            'user'      => ['employeeId' => $claims['employee_id'], 'name' => $claims['name'], 'roles' => [$claims['role']], 'projects' => $claims['projects']],
        ]);
    }
}
