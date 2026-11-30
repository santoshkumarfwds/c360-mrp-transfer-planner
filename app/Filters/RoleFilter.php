<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Usage: 'filter' => 'role:planner,admin'. Returns 403 FORBIDDEN JSON otherwise. Runs after 'auth'. */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $role = AuthContext::user()['role'] ?? null;

        if ($role !== null && in_array($role, (array) $arguments, true)) {
            return null;
        }

        return service('response')->setStatusCode(403)
            ->setJSON(['error' => 'FORBIDDEN', 'message' => 'Your role cannot do this.']);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
