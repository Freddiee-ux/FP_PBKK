<?php

namespace App\Controllers;

use App\Exceptions\AppError;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

abstract class ApiController extends BaseController
{
    use ResponseTrait;

    /**
     * Execute action and map AppError exceptions to JSON responses.
     *
     * @param callable(): ResponseInterface $fn
     */
    protected function run(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (AppError $e) {
            $payload = ['message' => $e->getMessage()];
            if ($e->errors !== []) {
                $payload['errors'] = $e->errors;
            }
            return $this->respond($payload, $e->getCode() ?: 400);
        }
    }

    /**
     * Read request payload from JSON body or form data.
     *
     * @return array<string, mixed>
     */
    protected function input(): array
    {
        $contentType = $this->request->getHeaderLine('Content-Type');
        if (str_contains($contentType, 'application/json')) {
            $data = $this->request->getJSON(true);
            return is_array($data) ? $data : [];
        }

        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }

        $raw = $this->request->getRawInput();
        return is_array($raw) ? $raw : [];
    }
}
