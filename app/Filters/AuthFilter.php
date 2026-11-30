<?php

namespace App\Filters;

use App\Libraries\AuthContext;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Pages: session required, else redirect to login.
 * API: a valid "Authorization: Bearer <jwt>" or a session; else 401 UNAUTHENTICATED.
 */
class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $isApi = str_starts_with(ltrim($request->getPath(), '/'), 'api/');
        AuthContext::setBearerUser(null); // never carry a token user over from an earlier request in the same process

        if ($isApi && ($jwt = AuthContext::bearer($request)) !== null) {
            $user = AuthContext::fromToken($jwt);
            if ($user === null) {
                return service('response')->setStatusCode(401)
                    ->setJSON(['error' => 'UNAUTHENTICATED', 'message' => 'Token is missing, expired or invalid.']);
            }
            AuthContext::setBearerUser($user);

            return null;
        }

        if (session('user')) {
            return null;
        }

        if ($isApi) {
            return service('response')->setStatusCode(401)
                ->setJSON(['error' => 'UNAUTHENTICATED', 'message' => 'Sign in again.']);
        }

        session()->set('redirect_after_login', current_url());

        return redirect()->route('login');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
