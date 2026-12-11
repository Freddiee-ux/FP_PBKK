<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Filters\MerchantFilter;
use App\Models\MerchantHourModel;
use App\Models\MerchantModel;
use App\Services\MerchantService;
use CodeIgniter\HTTP\ResponseInterface;

class ProfileController extends ApiController
{
    public function show(): ResponseInterface
    {
        return $this->run(function () {
            $merchantId = (int) MerchantFilter::$merchantId;
            $merchant   = (new MerchantModel())->find($merchantId);
            $hours      = (new MerchantHourModel())
                ->where('merchant_id', $merchantId)
                ->orderBy('day_of_week', 'ASC')
                ->findAll();

            return $this->respond(['merchant' => $merchant, 'hours' => $hours]);
        });
    }

    public function update(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $rules = [
                'name'         => 'if_exist|min_length[2]|max_length[120]',
                'description'  => 'permit_empty|max_length[2000]',
                'stall_number' => 'permit_empty|max_length[30]',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data profil tidak valid', 422, $this->validator->getErrors());
            }

            $updated = (new MerchantService())->updateProfile(
                (int) MerchantFilter::$merchantId,
                $data,
                (int) session()->get('user_id')
            );

            return $this->respond($updated);
        });
    }

    public function updateHours(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $hours = $data['hours'] ?? null;
            if (! is_array($hours)) {
                throw new AppError('Daftar jam buka wajib diisi', 422);
            }

            $saved = (new MerchantService())->setHours(
                (int) MerchantFilter::$merchantId,
                $hours,
                (int) session()->get('user_id')
            );

            return $this->respond($saved);
        });
    }

    public function setOpen(): ResponseInterface
    {
        return $this->run(function () {
            $data = $this->input();
            if (! array_key_exists('is_open', $data)) {
                throw new AppError('Status buka/tutup wajib diisi', 422);
            }

            $isOpen  = filter_var($data['is_open'], FILTER_VALIDATE_BOOL);
            $updated = (new MerchantService())->setOpen(
                (int) MerchantFilter::$merchantId,
                $isOpen,
                (int) session()->get('user_id')
            );

            return $this->respond($updated);
        });
    }
}
