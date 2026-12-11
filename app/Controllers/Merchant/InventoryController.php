<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Filters\MerchantFilter;
use App\Services\InventoryService;
use CodeIgniter\HTTP\ResponseInterface;

class InventoryController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $rows = (new InventoryService())->listForMerchant((int) MerchantFilter::$merchantId);
            return $this->respond($rows);
        });
    }

    public function update(int $menuId): ResponseInterface
    {
        return $this->run(function () use ($menuId) {
            $data = $this->input();
            if (! array_key_exists('daily_stock', $data) || ! is_numeric($data['daily_stock'])) {
                throw new AppError('Stok harian wajib berupa angka', 422);
            }

            $row = (new InventoryService())->adjust(
                (int) MerchantFilter::$merchantId,
                $menuId,
                (int) $data['daily_stock'],
                (int) session()->get('user_id')
            );

            return $this->respond($row);
        });
    }
}
