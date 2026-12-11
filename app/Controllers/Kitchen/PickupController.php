<?php

namespace App\Controllers\Kitchen;

use App\Controllers\ApiController;
use App\Filters\MerchantFilter;
use App\Services\PickupService;
use CodeIgniter\HTTP\ResponseInterface;

class PickupController extends ApiController
{
    public function redeem(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $code  = (string) ($data['code'] ?? ($data['qr_token'] ?? ''));
            $order = (new PickupService())->redeem(
                (int) MerchantFilter::$merchantId,
                $code,
                (int) session()->get('user_id')
            );

            return $this->respond($order);
        });
    }
}
