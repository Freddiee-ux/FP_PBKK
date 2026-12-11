<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Filters\MerchantFilter;
use App\Services\DashboardService;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new DashboardService())->forMerchant((int) MerchantFilter::$merchantId)));
    }
}
