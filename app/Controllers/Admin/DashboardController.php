<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Services\DashboardService;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => $this->respond((new DashboardService())->forAdmin()));
    }
}
