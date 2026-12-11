<?php

namespace App\Controllers\Customer;

use App\Controllers\ApiController;
use App\Exceptions\AppError;
use App\Services\ExpirationService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PickupService;
use CodeIgniter\HTTP\ResponseInterface;

class OrderController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            $customerId = (int) session()->get('user_id');
            $status     = trim((string) $this->request->getGet('status'));

            $builder = db_connect()->table('orders')
                ->where('customer_id', $customerId)
                ->orderBy('created_at', 'DESC');

            if ($status !== '') {
                $builder->where('status', strtoupper($status));
            }

            return $this->respond($builder->get()->getResultArray());
        });
    }

    public function show(string $orderCode): ResponseInterface
    {
        return $this->run(function () use ($orderCode) {
            $order = $this->findOwned($orderCode);
            $orderId = (int) $order['id'];

            (new ExpirationService())->expireOne($orderId);

            $db       = db_connect();
            $order    = $db->table('orders')->where('id', $orderId)->get()->getRowArray();
            $items    = $db->table('order_items')->where('order_id', $orderId)->get()->getResultArray();
            $payments = $db->table('payments')->where('order_id', $orderId)->orderBy('attempt_no', 'ASC')->get()->getResultArray();
            $timeline = $db->table('order_status_history')->where('order_id', $orderId)->orderBy('id', 'ASC')->get()->getResultArray();
            $pickup   = $db->table('pickup_codes')->select('code, status, used_at')->where('order_id', $orderId)->get()->getRowArray();

            return $this->respond([
                'order'              => $order,
                'items'              => $items,
                'payments'           => $payments,
                'timeline'           => $timeline,
                'estimated_ready_at' => (new OrderService())->estimateReady($order),
                'pickup'             => $pickup,
            ]);
        });
    }

    public function qrSvg(string $orderCode): ResponseInterface
    {
        return $this->run(function () use ($orderCode) {
            $order = $this->findOwned($orderCode);
            $pc    = db_connect()->table('pickup_codes')->where('order_id', (int) $order['id'])->get()->getRowArray();
            if (! $pc) {
                throw new AppError('Kode ambil belum tersedia', 404);
            }

            $svg = (new PickupService())->qrSvg((string) $pc['qr_token']);
            return $this->response->setStatusCode(200)->setContentType('image/svg+xml')->setBody($svg);
        });
    }

    public function cancel(string $orderCode): ResponseInterface
    {
        return $this->run(function () use ($orderCode) {
            $order = (new OrderService())->cancel((int) session()->get('user_id'), $orderCode);
            return $this->respond($order);
        });
    }

    public function newPaymentAttempt(string $orderCode): ResponseInterface
    {
        return $this->run(function () use ($orderCode) {
            $payment = (new PaymentService())->newAttempt((int) session()->get('user_id'), $orderCode);
            return $this->respondCreated($payment);
        });
    }

    private function findOwned(string $orderCode): array
    {
        $order = db_connect()->table('orders')
            ->where('order_code', $orderCode)
            ->where('customer_id', (int) session()->get('user_id'))
            ->get()
            ->getRowArray();

        if (! $order) {
            throw new AppError('Pesanan tidak ditemukan', 404);
        }

        return $order;
    }
}
