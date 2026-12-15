<?php

namespace App\Filters;

use App\Controllers\SpaController;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * GET / serves two audiences: a browser navigating to the site gets the
 * landing page (public/landing.html), every API client keeps getting the
 * catalog JSON from CatalogController::index.
 */
class SpaLandingFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! SpaController::wantsHtml($request)) {
            return null;
        }

        $frontendUrl = env('FRONTEND_URL');
        if (is_string($frontendUrl) && trim($frontendUrl) !== '') {
            return redirect()->to(rtrim(trim($frontendUrl), '/') . '/');
        }

        return SpaController::htmlResponse(FCPATH . 'landing.html');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
