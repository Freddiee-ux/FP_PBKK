<?php

namespace App\Controllers\Merchant;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Filters\MerchantFilter;
use App\Services\MerchantService;
use CodeIgniter\HTTP\ResponseInterface;

class StaffController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $rows = db_connect()->table('merchant_staff ms')
                ->select('u.id AS user_id, u.name, u.email, u.phone, u.is_active, ms.created_at')
                ->join('users u', 'u.id = ms.user_id')
                ->where('ms.merchant_id', (int) MerchantFilter::$merchantId)
                ->orderBy('ms.id', 'ASC')
                ->get()
                ->getResultArray();

            return $this->respond($rows);
        });
    }

    public function create(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $rules = [
                'name'     => 'required|min_length[2]|max_length[100]',
                'email'    => 'required|valid_email|max_length[150]',
                'phone'    => 'permit_empty|max_length[30]',
                'password' => 'required|min_length[8]|max_length[128]',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data staf tidak valid', 422, $this->validator->getErrors());
            }

            $staff = (new MerchantService())->addStaff(
                (int) MerchantFilter::$merchantId,
                $data,
                (int) session()->get('user_id')
            );

            return $this->respondCreated($staff);
        });
    }

    public function delete(int $staffUserId): ResponseInterface
    {
        return $this->run(function () use ($staffUserId) {
            (new MerchantService())->removeStaff(
                (int) MerchantFilter::$merchantId,
                $staffUserId,
                (int) session()->get('user_id')
            );

            return $this->respond(['message' => 'Staf dilepas']);
        });
    }
}
