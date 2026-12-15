<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Serves the browser front-end (public/app.html) for page navigations to
 * paths the API does not own, such as /menu, /pesanan or /dapur.
 *
 * Only real browser navigations get the shell: the request must accept
 * text/html and must not be a fetch/XHR asking for JSON. Everything else
 * still ends in a 404, so unknown API paths (GET /logout, for one) keep
 * their old behaviour.
 */
class SpaController extends BaseController
{
    public function app(): ResponseInterface
    {
        if (! self::wantsHtml($this->request)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $frontendUrl = env('FRONTEND_URL');
        if (is_string($frontendUrl) && trim($frontendUrl) !== '') {
            $path  = ltrim($this->request->getUri()->getPath(), '/');
            $query = $this->request->getUri()->getQuery();
            $target = rtrim(trim($frontendUrl), '/') . '/' . $path . ($query !== '' ? '?' . $query : '');

            return redirect()->to($target);
        }

        return self::htmlResponse(FCPATH . 'app.html');
    }

    public static function wantsHtml(RequestInterface $request): bool
    {
        if (strtoupper($request->getMethod()) !== 'GET') {
            return false;
        }

        $accept = strtolower($request->getHeaderLine('Accept'));
        if ($accept === '' || ! str_contains($accept, 'text/html')) {
            return false;
        }

        $requestedWith = strtolower($request->getHeaderLine('X-Requested-With'));

        return $requestedWith !== 'xmlhttprequest';
    }

    /**
     * Reads a static HTML file, fills in the base href and the CSRF token,
     * and returns it as a no-store HTML response.
     */
    public static function htmlResponse(string $file): ResponseInterface
    {
        $html = is_file($file) ? (string) file_get_contents($file) : '';
        if ($html === '') {
            throw PageNotFoundException::forPageNotFound();
        }

        $base  = rtrim(base_url('/'), '/') . '/';
        $token = csrf_hash();
        $html  = str_replace(
            ['{{BASE_HREF}}', '{{API_BASE}}', '{{CSRF_TOKEN}}', '{{CSRF_HEADER}}'],
            [esc($base, 'attr'), '', esc($token, 'attr'), esc(config('Security')->headerName, 'attr')],
            $html,
        );

        return service('response')
            ->setStatusCode(200)
            ->setContentType('text/html', 'UTF-8')
            ->setHeader('Cache-Control', 'no-store')
            ->setBody($html);
    }
}
