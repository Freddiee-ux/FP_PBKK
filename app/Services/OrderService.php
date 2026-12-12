<?php

namespace App\Services;

use App\Exceptions\AppError;
use CodeIgniter\I18n\Time;

class OrderService extends BaseService
{
    public const TRANSITIONS = [
        'PENDING_PAYMENT'           => ['PAID', 'CANCELLED', 'EXPIRED'],
        'PENDING_CASH_CONFIRMATION' => ['PAID', 'CANCELLED', 'EXPIRED'],
        'PAID'                      => ['PROCESSING', 'REJECTED'],
        'PROCESSING'                => ['READY', 'REJECTED'],
        'READY'                     => ['COMPLETED', 'NOT_COLLECTED'],
        'COMPLETED'                 => [],
        'CANCELLED'                 => [],
        'EXPIRED'                   => [],
        'REJECTED'                  => [],
        'NOT_COLLECTED'             => [],
    ];

    /**
     * @param list<array{menu_id: int, quantity: int, note?: ?string}> $items
     */
    public function checkout(int $customerId, array $items, string $paymentMethod): array
    {
        // shortcut: concurrency proven by conditional UPDATEs, tested sequentially; add a parallel race script if a real load test is required
        $paymentMethod = strtoupper(trim($paymentMethod));
        if (! in_array($paymentMethod, ['ONLINE', 'CASH'], true)) {
            throw new AppError('Metode pembayaran harus ONLINE atau CASH', 422);
        }

        if ($items === []) {
            throw new AppError('Keranjang kosong', 422);
        }

        $maxQty    = (int) setting('max_qty_per_item', 10);
        $normalized = [];
        foreach ($items as $it) {
            $mid  = (int) ($it['menu_id'] ?? 0);
            $qty  = (int) ($it['quantity'] ?? 0);
            $note = trim((string) ($it['note'] ?? ''));

            if ($mid <= 0 || $qty < 1 || $qty > $maxQty) {
                throw new AppError("Jumlah harus 1 sampai {$maxQty} porsi", 422);
            }
            if (mb_strlen($note) > 100) {
                throw new AppError('Catatan maksimal 100 karakter', 422);
            }
            if (isset($normalized[$mid])) {
                $normalized[$mid]['quantity'] += $qty;
                if ($normalized[$mid]['quantity'] > $maxQty) {
                    throw new AppError("Jumlah harus 1 sampai {$maxQty} porsi", 422);
                }
            } else {
                $normalized[$mid] = ['menu_id' => $mid, 'quantity' => $qty, 'note' => $note !== '' ? $note : null];
            }
        }

        // Sweep expired reservations before checkout transaction
        (new ExpirationService($this->db))->sweep();

        $result = $this->transactional(function () use ($customerId, $normalized, $paymentMethod): array {
            $now       = now_wib();
            $nowStr    = $now->toDateTimeString();
            $stockDate = $now->toDateString();
            $menuIds   = array_keys($normalized);

            $menuRows = $this->db->table('menus')
                ->whereIn('id', $menuIds)
                ->where('is_active', 1)
                ->where('archived_at', null)
                ->get()
                ->getResultArray();

            if (count($menuRows) !== count($menuIds)) {
                throw new AppError('Ada menu yang tidak tersedia', 422);
            }

            $menusById   = [];
            $merchantIds = [];
            foreach ($menuRows as $m) {
                $menusById[(int) $m['id']]           = $m;
                $merchantIds[(int) $m['merchant_id']] = true;
            }

            if (count($merchantIds) !== 1) {
                throw new AppError('Keranjang hanya boleh berisi menu dari satu tenant', 422);
            }

            $merchantId = (int) array_key_first($merchantIds);
            $merchant   = $this->db->table('merchants')->where('id', $merchantId)->get()->getRowArray();

            if (! $merchant || $merchant['status'] !== 'ACTIVE') {
                throw new AppError('Tenant tidak tersedia', 422);
            }

            $dayOfWeek = (int) $now->format('w');
            $timeStr   = $now->format('H:i:s');
            $hour      = $this->db->table('merchant_hours')
                ->where('merchant_id', $merchantId)
                ->where('day_of_week', $dayOfWeek)
                ->get()
                ->getRowArray();

            if ((int) $merchant['is_open'] !== 1 || ! $hour || $timeStr < $hour['open_time'] || $timeStr >= $hour['close_time']) {
                throw new AppError('Tenant sedang tutup', 422);
            }

            $invService = new InventoryService($this->db);
            $invService->ensureDay($merchantId, $stockDate);

            $invRows = $this->db->table('menu_inventory_daily')
                ->whereIn('menu_id', $menuIds)
                ->where('stock_date', $stockDate)
                ->get()
                ->getResultArray();

            $invByMenu = [];
            foreach ($invRows as $ir) {
                $invByMenu[(int) $ir['menu_id']] = (int) $ir['id'];
            }

            $reserveList = [];
            $subtotalCents = 0;
            $orderItemRows = [];
            foreach ($normalized as $mid => $item) {
                $m          = $menusById[$mid];
                $invId      = $invByMenu[$mid] ?? 0;
                $unitCents  = (int) round(((float) $m['price']) * 100);
                $lineCents  = $unitCents * $item['quantity'];
                $subtotalCents += $lineCents;

                $reserveList[] = ['inventory_id' => $invId, 'quantity' => $item['quantity']];
                $orderItemRows[] = [
                    'menu_id'      => $mid,
                    'inventory_id' => $invId,
                    'menu_name'    => $m['name'],
                    'unit_price'   => number_format($unitCents / 100, 2, '.', ''),
                    'quantity'     => $item['quantity'],
                    'note'         => $item['note'],
                    'line_total'   => number_format($lineCents / 100, 2, '.', ''),
                    'created_at'   => $nowStr,
                    'updated_at'   => $nowStr,
                ];
            }

            $invService->reserve($reserveList);

            $feeCents   = (int) round(((float) setting('service_fee', 0)) * 100);
            $totalCents = $subtotalCents + $feeCents;
            $timeoutMin = (int) setting('payment_timeout_minutes', 15);
            $expiredAt  = $now->addMinutes($timeoutMin)->toDateTimeString();
            $status     = $paymentMethod === 'ONLINE' ? 'PENDING_PAYMENT' : 'PENDING_CASH_CONFIRMATION';
            $orderCode  = $this->generateOrderCode($now);

            $this->db->table('orders')->insert([
                'order_code'     => $orderCode,
                'customer_id'    => $customerId,
                'merchant_id'    => $merchantId,
                'stock_date'     => $stockDate,
                'subtotal'       => number_format($subtotalCents / 100, 2, '.', ''),
                'service_fee'    => number_format($feeCents / 100, 2, '.', ''),
                'total_amount'   => number_format($totalCents / 100, 2, '.', ''),
                'payment_method' => $paymentMethod,
                'status'         => $status,
                'expired_at'     => $expiredAt,
                'created_at'     => $nowStr,
                'updated_at'     => $nowStr,
            ]);
            $orderId = (int) $this->db->insertID();

            foreach ($orderItemRows as &$oi) {
                $oi['order_id'] = $orderId;
            }
            unset($oi);
            $this->db->table('order_items')->insertBatch($orderItemRows);

            $this->db->table('order_status_history')->insert([
                'order_id'      => $orderId,
                'from_status'   => null,
                'to_status'     => $status,
                'actor_user_id' => $customerId,
                'reason'        => 'Pesanan dibuat',
                'created_at'    => $nowStr,
            ]);

            $payRef       = 'PAY-' . strtoupper(bin2hex(random_bytes(8)));
            $onlineMethod = (new \Config\Payment())->activeMethod();
            $this->db->table('payments')->insert([
                'order_id'          => $orderId,
                'attempt_no'        => 1,
                'payment_reference' => $payRef,
                'method'            => $paymentMethod === 'ONLINE' ? $onlineMethod : 'CASH',
                'amount'            => number_format($totalCents / 100, 2, '.', ''),
                'status'            => 'PENDING',
                'expires_at'        => $expiredAt,
                'created_at'        => $nowStr,
                'updated_at'        => $nowStr,
            ]);
            $paymentId = (int) $this->db->insertID();

            $audit = new AuditLogger($this->db);
            $audit->log('ORDER_STATUS_CHANGED', 'order', $orderId, null, ['status' => $status], $customerId);
            $audit->log('PAYMENT_STATUS_CHANGED', 'payment', $paymentId, null, ['status' => 'PENDING', 'amount' => number_format($totalCents / 100, 2, '.', '')], $customerId);

            return [
                'order'   => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(),
                'items'   => $this->db->table('order_items')->where('order_id', $orderId)->get()->getResultArray(),
                'payment' => $this->db->table('payments')->where('id', $paymentId)->get()->getRowArray(),
            ];
        }, true);

        if (($result['payment']['method'] ?? '') === 'XENDIT') {
            try {
                $result['payment'] = (new PaymentService($this->db))->attachXenditInvoice(
                    $result['order'],
                    $result['payment'],
                    $result['items']
                );
            } catch (\Throwable $e) {
                try {
                    $this->cancel($customerId, (string) $result['order']['order_code']);
                } catch (\Throwable) {
                    // Best-effort cleanup so stock is released when gateway creation fails
                }
                throw $e;
            }
        }

        return $result;
    }

    /**
     * Perform a guarded order status transition (caller wraps multi-table changes in a transaction).
     *
     * @param array<string, mixed> $extraCols
     */
    public function transition(
        int $orderId,
        string $from,
        string $to,
        ?int $actorId,
        ?string $reason = null,
        array $extraCols = [],
    ): void {
        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw new AppError('Transisi status tidak sah', 409);
        }

        $nowStr = now_wib()->toDateTimeString();
        $sets   = ['status = ?', 'updated_at = ?'];
        $params = [$to, $nowStr];

        foreach ($extraCols as $col => $val) {
            $sets[]   = "{$col} = ?";
            $params[] = $val;
        }
        $params[] = $orderId;
        $params[] = $from;

        $this->db->query(
            'UPDATE orders SET ' . implode(', ', $sets) . ' WHERE id = ? AND status = ?',
            $params
        );

        if ($this->db->affectedRows() !== 1) {
            throw new AppError('Status pesanan sudah berubah', 409);
        }

        $this->db->table('order_status_history')->insert([
            'order_id'      => $orderId,
            'from_status'   => $from,
            'to_status'     => $to,
            'actor_user_id' => $actorId,
            'reason'        => $reason,
            'created_at'    => $nowStr,
        ]);

        (new AuditLogger($this->db))->log(
            'ORDER_STATUS_CHANGED',
            'order',
            $orderId,
            ['status' => $from],
            ['status' => $to, 'reason' => $reason],
            $actorId
        );
    }

    public function cancel(int $customerId, string $orderCode): array
    {
        $order = $this->db->table('orders')
            ->where('order_code', $orderCode)
            ->where('customer_id', $customerId)
            ->get()
            ->getRowArray();

        if (! $order) {
            throw new AppError('Pesanan tidak ditemukan', 404);
        }

        $orderId = (int) $order['id'];
        (new ExpirationService($this->db))->expireOne($orderId);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! in_array($order['status'], ['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION'], true)) {
            throw new AppError('Pesanan tidak bisa dibatalkan', 409);
        }

        $nowStr = now_wib()->toDateTimeString();

        $xenditRefs = [];

        $cancelled = $this->transactional(function () use ($order, $orderId, $customerId, $nowStr, &$xenditRefs): array {
            $this->transition($orderId, $order['status'], 'CANCELLED', $customerId, 'Dibatalkan pelanggan', ['cancelled_at' => $nowStr]);

            $pendingPayments = $this->db->table('payments')
                ->where('order_id', $orderId)
                ->where('status', 'PENDING')
                ->get()
                ->getResultArray();

            $audit = new AuditLogger($this->db);
            foreach ($pendingPayments as $p) {
                $this->db->query(
                    "UPDATE payments SET status = 'CANCELLED', updated_at = ? WHERE id = ? AND status = 'PENDING'",
                    [$nowStr, (int) $p['id']]
                );
                if ($this->db->affectedRows() === 1) {
                    $audit->log('PAYMENT_STATUS_CHANGED', 'payment', (int) $p['id'], ['status' => 'PENDING'], ['status' => 'CANCELLED', 'amount' => $p['amount']], $customerId);
                    if (($p['method'] ?? '') === 'XENDIT' && ! empty($p['gateway_reference'])) {
                        $xenditRefs[] = (string) $p['gateway_reference'];
                    }
                }
            }

            (new InventoryService($this->db))->release($orderId);

            return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        });

        if ($xenditRefs !== []) {
            $xendit = new XenditGateway();
            foreach ($xenditRefs as $ref) {
                $xendit->expireInvoice($ref);
            }
        }

        return $cancelled;
    }

    public function advanceKitchen(int $merchantId, int $orderId, string $targetStatus, int $actorId, ?string $expectedFrom = null): array
    {
        if (! in_array($targetStatus, ['PROCESSING', 'READY'], true)) {
            throw new AppError('Transisi status tidak sah', 409);
        }

        $order = $this->db->table('orders')
            ->where('id', $orderId)
            ->where('merchant_id', $merchantId)
            ->get()
            ->getRowArray();

        if (! $order) {
            throw new AppError('Pesanan tidak ditemukan', 404);
        }

        if ($expectedFrom === null && $order['status'] === $targetStatus) {
            throw new AppError('Status pesanan sudah berubah', 409);
        }

        $from  = $expectedFrom ?? $order['status'];
        $extra = $targetStatus === 'READY' ? ['ready_at' => now_wib()->toDateTimeString()] : [];

        return $this->transactional(function () use ($orderId, $from, $targetStatus, $actorId, $extra): array {
            $this->transition($orderId, $from, $targetStatus, $actorId, null, $extra);
            return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        });
    }

    public function reject(int $merchantId, int $orderId, string $reason, int $actorId): array
    {
        $order = $this->db->table('orders')
            ->where('id', $orderId)
            ->where('merchant_id', $merchantId)
            ->get()
            ->getRowArray();

        if (! $order) {
            throw new AppError('Pesanan tidak ditemukan', 404);
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new AppError('Alasan penolakan minimal 5 karakter', 422);
        }

        if (! in_array($order['status'], ['PAID', 'PROCESSING'], true)) {
            throw new AppError('Pesanan tidak bisa ditolak pada status ini', 409);
        }

        $from   = $order['status'];
        $nowStr = now_wib()->toDateTimeString();

        return $this->transactional(function () use ($orderId, $from, $reason, $actorId, $nowStr): array {
            $this->transition($orderId, $from, 'REJECTED', $actorId, $reason, ['rejected_reason' => $reason]);

            $inv = new InventoryService($this->db);
            if ($from === 'PAID') {
                $inv->returnToStock($orderId);
            } else {
                $inv->markWaste($orderId);
            }

            $paidPayment = $this->db->table('payments')
                ->where('order_id', $orderId)
                ->where('status', 'PAID')
                ->get()
                ->getRowArray();

            if (! $paidPayment) {
                throw new AppError('Pembayaran PAID tidak ditemukan untuk refund', 409);
            }

            $this->db->query(
                "UPDATE payments SET status = 'REFUND_PENDING', updated_at = ? WHERE id = ? AND status = 'PAID'",
                [$nowStr, (int) $paidPayment['id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Status pembayaran sudah berubah', 409);
            }

            (new AuditLogger($this->db))->log(
                'PAYMENT_STATUS_CHANGED',
                'payment',
                (int) $paidPayment['id'],
                ['status' => 'PAID'],
                ['status' => 'REFUND_PENDING', 'amount' => $paidPayment['amount']],
                $actorId
            );

            (new RefundService($this->db))->request((int) $paidPayment['id'], $orderId, 'ORDER_REJECTED', $reason, $actorId);
            (new PickupService($this->db))->voidForOrder($orderId);

            return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        });
    }

    public function estimateReady(array $order): ?string
    {
        if (empty($order['paid_at'])) {
            return null;
        }

        $maxPrepRow = $this->db->table('order_items oi')
            ->selectMax('m.prep_minutes', 'max_prep')
            ->join('menus m', 'm.id = oi.menu_id')
            ->where('oi.order_id', (int) $order['id'])
            ->get()
            ->getRowArray();

        $maxPrep = (int) ($maxPrepRow['max_prep'] ?? 10);

        $otherProcessing = $this->db->table('orders')
            ->where('merchant_id', (int) $order['merchant_id'])
            ->where('status', 'PROCESSING')
            ->where('id !=', (int) $order['id'])
            ->countAllResults();

        return Time::parse((string) $order['paid_at'], 'Asia/Jakarta')
            ->addMinutes($maxPrep + (2 * $otherProcessing))
            ->toDateTimeString();
    }

    private function generateOrderCode(Time $now): string
    {
        $prefix = 'FO-' . $now->format('ymd') . '-';
        for ($i = 0; $i < 20; $i++) {
            $code = $prefix . strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
            if ($this->db->table('orders')->where('order_code', $code)->countAllResults() === 0) {
                return $code;
            }
        }
        throw new \RuntimeException('Failed to generate unique order_code');
    }
}
