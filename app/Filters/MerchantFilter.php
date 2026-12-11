<?php

namespace App\Filters;

use App\Services\MerchantService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class MerchantFilter implements FilterInterface
{
    public static ?int $merchantId = null;

    public function before(RequestInterface $request, $arguments = null)
    {
        self::$merchantId = null;

        $userId = (int) session()->get('user_id');
        $role   = (string) session()->get('role_name');

        $merchantId = (new MerchantService())->resolveMerchantIdForUser($userId, $role);
        if ($merchantId === null) {
            return service('response')
                ->setStatusCode(403)
                ->setJSON(['message' => 'Akses tenant tidak tersedia']);
        }

        self::$merchantId = $merchantId;
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
