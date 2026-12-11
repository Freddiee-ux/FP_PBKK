<?php

namespace App\Controllers\Admin;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Models\MerchantModel;
use App\Services\InventoryService;
use App\Services\MerchantService;
use CodeIgniter\HTTP\ResponseInterface;

class MerchantController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $q       = trim((string) $this->request->getGet('q'));
            $builder = db_connect()->table('merchants m')
                ->select('m.*, u.name AS owner_name, u.email AS owner_email')
                ->join('users u', 'u.id = m.owner_user_id');

            if ($q !== '') {
                $builder->groupStart()
                    ->like('m.name', $q)
                    ->orLike('m.stall_number', $q)
                    ->groupEnd();
            }

            return $this->respond($builder->orderBy('m.id', 'DESC')->get()->getResultArray());
        });
    }

    public function create(): ResponseInterface
    {
        return $this->run(function () {
            $data  = $this->input();
            $rules = [
                'name'           => 'required|min_length[2]|max_length[120]',
                'owner_name'     => 'required|min_length[2]|max_length[100]',
                'owner_email'    => 'required|valid_email|max_length[150]',
                'owner_phone'    => 'permit_empty|max_length[30]',
                'owner_password' => 'required|min_length[8]|max_length[128]',
            ];

            if (! $this->validateData($data, $rules)) {
                throw new AppError('Data merchant tidak valid', 422, $this->validator->getErrors());
            }

            $merchant = (new MerchantService())->create($data, (int) session()->get('user_id'));
            return $this->respondCreated($merchant);
        });
    }

    /**
     * Read-only overview for Super Admin: merchant + menus + today's inventory + active orders.
     */
    public function show(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $merchant = (new MerchantModel())->find($id);
            if (! $merchant) {
                throw new AppError('Tenant tidak ditemukan', 404);
            }

            $menus     = db_connect()->table('menus')->where('merchant_id', $id)->get()->getResultArray();
            $inventory = (new InventoryService())->listForMerchant($id);
            $orders    = db_connect()->table('orders')
                ->where('merchant_id', $id)
                ->whereIn('status', ['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION', 'PAID', 'PROCESSING', 'READY'])
                ->orderBy('created_at', 'DESC')
                ->get()
                ->getResultArray();

            return $this->respond([
                'merchant'  => $merchant,
                'menus'     => $menus,
                'inventory' => $inventory,
                'orders'    => $orders,
            ]);
        });
    }

    public function archive(int $id): ResponseInterface
    {
        return $this->run(function () use ($id) {
            $merchant = (new MerchantService())->archive($id, (int) session()->get('user_id'));
            return $this->respond($merchant);
        });
    }
}
