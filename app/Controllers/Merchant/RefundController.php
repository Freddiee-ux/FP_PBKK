<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Filters\MerchantFilter;
use App\Services\RefundService;
use CodeIgniter\HTTP\ResponseInterface;

class RefundController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->listForMerchant((int) MerchantFilter::$merchantId)));
    }

    public function process(int $refundId): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->process(
            $refundId,
            (int) session()->get('user_id'),
            (string) session()->get('role_name'),
            (int) MerchantFilter::$merchantId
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
                (string) session()->get('role_name'),
                (int) MerchantFilter::$merchantId
            ));
        });
    }

    public function retry(int $refundId): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new RefundService())->retry(
            $refundId,
            (int) session()->get('user_id'),
            (string) session()->get('role_name'),
            (int) MerchantFilter::$merchantId
        )));
    }
}
