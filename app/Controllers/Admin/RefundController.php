<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Services\RefundService;
use CodeIgniter\HTTP\ResponseInterface;

class RefundController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->listForAdmin()));
    }

    public function process(int $refundId): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->process(
            $refundId,
            (int) session()->get('user_id'),
            'SUPER_ADMIN',
            null
        )));
    }

    public function markFailed(int $refundId): ResponseInterface
    {
        return $this->run(function () use ($refundId) {
            $data = $this->input();
            return $this->respond((new RefundService())->markFailed(
                $refundId,
                (string) ($data['reason'] ?? ''),
                (int) session()->get('user_id'),
                'SUPER_ADMIN',
                null
            ));
        });
    }

    public function retry(int $refundId): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->retry(
            $refundId,
            (int) session()->get('user_id'),
            'SUPER_ADMIN',
            null
        )));
    }
}
