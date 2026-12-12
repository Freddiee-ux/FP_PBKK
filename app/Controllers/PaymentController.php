<?php

namespace App\Controllers;

use App\Services\PaymentService;
use CodeIgniter\HTTP\ResponseInterface;

class PaymentController extends ApiController
{
    public function simulate(string $paymentReference): ResponseInterface
    {
        return $this->run(function () use ($paymentReference) {
            $data   = $this->input();
            $action = (string) ($data['action'] ?? 'PAY');
            $result = (new PaymentService())->simulate((int) session()->get('user_id'), $paymentReference, $action);

            return $this->respond($result);
        });
    }

    public function sync(string $paymentReference): ResponseInterface
    {
        return $this->run(function () use ($paymentReference) {
            $result = (new PaymentService())->syncXendit((int) session()->get('user_id'), $paymentReference);

            return $this->respond($result);
        });
    }
}
