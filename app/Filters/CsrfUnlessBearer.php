<?php

namespace App\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\RequestInterface;

/**
 * CSRF protects cookie sessions. Requests that authenticate with a Bearer token
 * carry no ambient credentials, so CSRF does not apply to them; AuthFilter still
 * verifies the token.
 */
class CsrfUnlessBearer extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (preg_match('/^Bearer\s+\S+$/i', $request->getHeaderLine('Authorization'))) {
            return null;
        }

        // Token login takes credentials in the body and sets no cookie: nothing for CSRF to protect.
        if (ltrim($request->getPath(), '/') === 'api/auth/login') {
            return null;
        }

        return parent::before($request, $arguments);
    }
}
