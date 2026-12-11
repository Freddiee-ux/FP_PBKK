<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Sends the current CSRF hash on every response as X-CSRF-TOKEN.
 *
 * Security::$regenerate is on, so the token changes after each verified
 * POST/PUT/PATCH/DELETE. The browser front-end (public/app) reads this header
 * after each call and uses the fresh value on the next state-changing request.
 */
class CsrfHeaderFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $response->setHeader('X-CSRF-TOKEN', csrf_hash());

        return $response;
    }
}
