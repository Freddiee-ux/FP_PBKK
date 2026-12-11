<?php

namespace App\Controllers\Kitchen;

use App\Controllers\ApiController;
use App\Filters\MerchantFilter;
use App\Services\ExpirationService;
use App\Services\PaymentService;
use CodeIgniter\HTTP\ResponseInterface;

class CashierController extends ApiController
{
    public function pending(): ResponseInterface
    {
        return $this->run(function () {
            (new ExpirationService())->sweep();

            $orders = db_connect()->table('orders')
                ->where('merchant_id', (int) MerchantFilter::$merchantId)
                ->where('status', 'PENDING_CASH_CONFIRMATION')
                ->orderBy('created_at', 'ASC')
                ->get()
                ->getResultArray();

            return $this->respond($orders);
        });
    }

    public function confirm(int $orderId): ResponseInterface
    {
        return $this->run(function () use ($orderId) {
            $res = (new PaymentService())->confirmCash(
                (int) MerchantFilter::$merchantId,
                $orderId,
                (int) session()->get('user_id')
            );

            return $this->respond($res);
        });
    }
}
