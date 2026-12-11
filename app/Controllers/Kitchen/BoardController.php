<?php

namespace App\Controllers\Kitchen;

use App\Controllers\ApiController;
use App\Filters\MerchantFilter;
use App\Services\ExpirationService;
use App\Services\OrderService;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

class BoardController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            (new ExpirationService())->sweep();

            $merchantId = (int) MerchantFilter::$merchantId;
            $db         = db_connect();
            $nowTs      = now_wib()->getTimestamp();

            $orders = $db->table('orders')
                ->where('merchant_id', $merchantId)
                ->whereIn('status', ['PAID', 'PROCESSING', 'READY'])
                ->orderBy('paid_at', 'ASC')
                ->get()
                ->getResultArray();

            $orderIds = array_map(static fn (array $o): int => (int) $o['id'], $orders);
            $itemsByOrder = [];
            if ($orderIds !== []) {
                $items = $db->table('order_items')->whereIn('order_id', $orderIds)->get()->getResultArray();
                foreach ($items as $it) {
                    $itemsByOrder[(int) $it['order_id']][] = $it;
                }
            }

            $board = ['PAID' => [], 'PROCESSING' => [], 'READY' => []];
            foreach ($orders as $o) {
                $o['items'] = $itemsByOrder[(int) $o['id']] ?? [];
                $refTime    = $o['paid_at'] ?? $o['created_at'];
                $o['waiting_seconds'] = $refTime ? max(0, $nowTs - Time::parse($refTime, 'Asia/Jakarta')->getTimestamp()) : 0;
                $board[$o['status']][] = $o;
            }

            return $this->respond($board);
        });
    }

    public function start(int $orderId): ResponseInterface
    {
        return $this->run(function () use ($orderId) {
            $data = $this->input();
            $from = isset($data['from_status']) ? (string) $data['from_status'] : null;
            $order = (new OrderService())->advanceKitchen(
                (int) MerchantFilter::$merchantId,
                $orderId,
                'PROCESSING',
                (int) session()->get('user_id'),
                $from
            );
            return $this->respond($order);
        });
    }

    public function ready(int $orderId): ResponseInterface
    {
        return $this->run(function () use ($orderId) {
            $data = $this->input();
            $from = isset($data['from_status']) ? (string) $data['from_status'] : null;
            $order = (new OrderService())->advanceKitchen(
                (int) MerchantFilter::$merchantId,
                $orderId,
                'READY',
                (int) session()->get('user_id'),
                $from
            );
            return $this->respond($order);
        });
    }

    public function reject(int $orderId): ResponseInterface
    {
        return $this->run(function () use ($orderId) {
            $data   = $this->input();
            $reason = (string) ($data['reason'] ?? '');
            $order  = (new OrderService())->reject(
                (int) MerchantFilter::$merchantId,
                $orderId,
                $reason,
                (int) session()->get('user_id')
            );
            return $this->respond($order);
        });
    }
}
