<?php

namespace App\Services;

use App\Exceptions\AppError;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use Config\Payment as PaymentConfig;
use Throwable;

class PaymentService extends BaseService
{
    private PaymentConfig $config;
    private ?XenditGateway $xendit;

    public function __construct(?BaseConnection $db = null, ?PaymentConfig $config = null, ?XenditGateway $xendit = null)
    {
        parent::__construct($db);
        $this->config = $config ?? new PaymentConfig();
        $this->xendit = $xendit;
    }

    private function xendit(): XenditGateway
    {
        return $this->xendit ??= new XenditGateway($this->config);
    }

    public function signPayload(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, $this->config->hmacSecret);
    }

    /**
     * Create a Xendit Invoice for an existing PENDING payment row and store gateway_reference & payment_url.
     *
     * @param array<string, mixed>       $order
     * @param array<string, mixed>       $payment
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed> Updated payment row
     */
    public function attachXenditInvoice(array $order, array $payment, array $items = []): array
    {
        $customer = $this->db->table('users')
            ->select('id, name, email, phone')
            ->where('id', (int) $order['customer_id'])
            ->get()
            ->getRowArray();

        $invoice = $this->xendit()->createInvoice($order, $payment, $items, $customer ?: null);

        $nowStr = now_wib()->toDateTimeString();
        $this->db->table('payments')
            ->where('id', (int) $payment['id'])
            ->update([
                'gateway_reference' => $invoice['gateway_reference'],
                'payment_url'       => $invoice['payment_url'],
                'updated_at'        => $nowStr,
            ]);

        return $this->db->table('payments')->where('id', (int) $payment['id'])->get()->getRowArray();
    }

    /**
     * Process signed payment callback per PRD §9.2 (simulator / generic HMAC webhook).
     *
     * @return array{code: int, body: array<string, mixed>}
     */
    public function handleCallback(string $rawBody, ?string $signature): array
    {
        $payload   = json_decode($rawBody, true);
        $payload   = is_array($payload) ? $payload : [];
        $cleanJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $eventId   = trim((string) ($payload['event_id'] ?? ''));
        $eventType = strtoupper((string) ($payload['status'] ?? 'UNKNOWN'));

        // 1. Verify HMAC-SHA256 from raw body
        $expected = $this->signPayload($rawBody);
        if ($signature === null || $signature === '' || ! hash_equals($expected, $signature)) {
            $this->logCallback(null, 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, false, 'INVALID_SIGNATURE');
            return ['code' => 401, 'body' => ['message' => 'Tanda tangan tidak valid']];
        }

        if ($eventId === '') {
            $this->logCallback(null, 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, true, 'MISSING_EVENT_ID');
            return ['code' => 422, 'body' => ['message' => 'event_id wajib diisi']];
        }

        return $this->processNormalizedEvent([
            'event_id'          => $eventId,
            'event_type'        => $eventType,
            'payment_reference' => (string) ($payload['payment_reference'] ?? ''),
            'currency'          => (string) ($payload['currency'] ?? ''),
            'amount'            => $payload['amount'] ?? null,
            'paid_at'           => $payload['paid_at'] ?? null,
            'gateway_reference' => $eventId,
            'failure_reason'    => (string) ($payload['failure_reason'] ?? 'Pembayaran gagal di simulator'),
            'paid_reason'       => 'Pembayaran online terverifikasi',
        ], $cleanJson);
    }

    /**
     * Process Xendit Invoice webhook callback (verified via X-Callback-Token header).
     *
     * @return array{code: int, body: array<string, mixed>}
     */
    public function handleXenditCallback(string $rawBody, ?string $callbackToken): array
    {
        $payload      = json_decode($rawBody, true);
        $payload      = is_array($payload) ? $payload : [];
        $cleanJson    = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $xenditStatus = strtoupper(trim((string) ($payload['status'] ?? 'UNKNOWN')));

        // 1. Verify Xendit webhook verification token
        if (! $this->xendit()->verifyWebhookToken($callbackToken)) {
            $this->logCallback(null, 'rejected:' . bin2hex(random_bytes(12)), 'XENDIT_' . $xenditStatus, $cleanJson, false, 'INVALID_SIGNATURE');
            return ['code' => 401, 'body' => ['message' => 'Token webhook Xendit tidak valid']];
        }

        return $this->processXenditPayload($payload, $cleanJson);
    }

    /**
     * Pull latest invoice status from Xendit API (useful on localhost when webhooks cannot reach the server).
     *
     * @return array<string, mixed>
     */
    public function syncXendit(int $customerId, string $paymentReference): array
    {
        $row = $this->db->table('payments p')
            ->select('p.*, o.customer_id, o.status AS order_status')
            ->join('orders o', 'o.id = p.order_id')
            ->where('p.payment_reference', $paymentReference)
            ->get()
            ->getRowArray();

        if (! $row || (int) $row['customer_id'] !== $customerId) {
            throw new AppError('Pembayaran tidak ditemukan', 404);
        }

        if ($row['method'] !== 'XENDIT') {
            throw new AppError('Sinkronisasi hanya berlaku untuk pembayaran Xendit', 422);
        }

        $orderId = (int) $row['order_id'];
        $payId   = (int) $row['id'];

        $gatewayStatus = strtoupper((string) $row['status']);

        if (! empty($row['gateway_reference']) && in_array($row['status'], ['PENDING', 'FAILED', 'EXPIRED'], true)) {
            $invoice       = $this->xendit()->getInvoice((string) $row['gateway_reference']);
            $gatewayStatus = strtoupper(trim((string) ($invoice['status'] ?? 'PENDING')));

            if (in_array($gatewayStatus, ['PAID', 'SETTLED', 'EXPIRED'], true)) {
                $cleanJson = json_encode($invoice, JSON_UNESCAPED_UNICODE);
                $res       = $this->processXenditPayload($invoice, $cleanJson === false ? '{}' : $cleanJson);
                if ($res['code'] >= 400 && $res['code'] !== 409) {
                    throw new AppError((string) ($res['body']['message'] ?? 'Gagal menyinkronkan pembayaran Xendit'), $res['code']);
                }
            }
        }

        return [
            'gateway_status' => $gatewayStatus,
            'order'          => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(),
            'payment'        => $this->db->table('payments')->where('id', $payId)->get()->getRowArray(),
            'pickup_code'    => $this->db->table('pickup_codes')->where('order_id', $orderId)->get()->getRowArray(),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{code: int, body: array<string, mixed>}
     */
    private function processXenditPayload(array $payload, string $cleanJson): array
    {
        $invoiceId    = trim((string) ($payload['id'] ?? ''));
        $externalId   = trim((string) ($payload['external_id'] ?? ''));
        $xenditStatus = strtoupper(trim((string) ($payload['status'] ?? 'UNKNOWN')));

        if ($invoiceId === '' || $externalId === '') {
            $this->logCallback(null, 'rejected:' . bin2hex(random_bytes(12)), 'XENDIT_' . $xenditStatus, $cleanJson, true, 'MISSING_EVENT_ID');
            return ['code' => 422, 'body' => ['message' => 'id dan external_id Xendit wajib diisi']];
        }

        if ($xenditStatus === 'PENDING') {
            return ['code' => 200, 'body' => ['status' => 'ignored']];
        }

        $mappedStatus = match ($xenditStatus) {
            'PAID', 'SETTLED' => 'PAID',
            'EXPIRED'         => 'FAILED',
            default           => 'UNKNOWN',
        };

        $amount   = $payload['paid_amount'] ?? $payload['amount'] ?? null;
        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'IDR')));
        $channel  = trim((string) ($payload['payment_channel'] ?? $payload['payment_method'] ?? ''));
        $paidDesc = $channel !== '' ? "Pembayaran Xendit ({$channel}) terverifikasi" : 'Pembayaran Xendit terverifikasi';

        return $this->processNormalizedEvent([
            'event_id'          => "xendit_{$invoiceId}_{$mappedStatus}",
            'event_type'        => $mappedStatus,
            'payment_reference' => $externalId,
            'currency'          => $currency,
            'amount'            => $amount,
            'paid_at'           => $payload['paid_at'] ?? null,
            'gateway_reference' => $invoiceId,
            'failure_reason'    => 'Invoice Xendit kedaluwarsa',
            'paid_reason'       => $paidDesc,
        ], $cleanJson);
    }

    /**
     * Shared atomic state-machine processor for verified payment callbacks (simulator & Xendit).
     *
     * @param array<string, mixed> $event
     * @return array{code: int, body: array<string, mixed>}
     */
    private function processNormalizedEvent(array $event, string $cleanJson): array
    {
        $eventId    = (string) $event['event_id'];
        $eventType  = (string) $event['event_type'];
        $ref        = (string) $event['payment_reference'];
        $currency   = (string) $event['currency'];
        $gatewayRef = (string) ($event['gateway_reference'] ?? $eventId);

        // 2. Idempotency check
        $existingLog = $this->db->table('payment_logs')->where('gateway_event_id', $eventId)->get()->getRowArray();
        if ($existingLog !== null) {
            $this->logCallback(
                $existingLog['payment_id'] ? (int) $existingLog['payment_id'] : null,
                'dup:' . bin2hex(random_bytes(12)),
                $eventType,
                $cleanJson,
                true,
                'DUPLICATE'
            );
            return ['code' => 200, 'body' => ['status' => 'duplicate', 'message' => 'duplicate']];
        }

        // 3. Find payment by payment_reference
        $payment = $this->db->table('payments')->where('payment_reference', $ref)->get()->getRowArray();
        if (! $payment) {
            $this->logCallback(null, 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, true, 'PAYMENT_NOT_FOUND');
            return ['code' => 404, 'body' => ['message' => 'Referensi pembayaran tidak ditemukan']];
        }

        // 4. Match currency IDR & exact amount
        $inCents = isset($event['amount']) && is_numeric($event['amount']) ? (int) round(((float) $event['amount']) * 100) : -1;
        $dbCents = (int) round(((float) $payment['amount']) * 100);
        if ($currency !== 'IDR' || $inCents !== $dbCents) {
            $this->logCallback((int) $payment['id'], 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, true, 'AMOUNT_OR_CURRENCY_MISMATCH');
            return ['code' => 422, 'body' => ['message' => 'Nominal atau mata uang tidak cocok']];
        }

        if (! in_array($eventType, ['PAID', 'FAILED'], true)) {
            $this->logCallback((int) $payment['id'], 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, true, 'INVALID_EVENT_STATUS');
            return ['code' => 422, 'body' => ['message' => 'Status callback tidak valid']];
        }

        $paymentId = (int) $payment['id'];
        $orderId   = (int) $payment['order_id'];
        $paidAt    = ! empty($event['paid_at'])
            ? Time::parse((string) $event['paid_at'], 'Asia/Jakarta')->setTimezone('Asia/Jakarta')->toDateTimeString()
            : now_wib()->toDateTimeString();

        // 5. Lock order & payment inside transaction and apply state machine
        try {
            $result = $this->transactional(function () use ($orderId, $paymentId, $eventId, $eventType, $gatewayRef, $cleanJson, $paidAt, $event): array {
                $order  = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();
                $pay    = $this->db->query('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId])->getRowArray();
                $nowStr = now_wib()->toDateTimeString();

                // Insert real event_id inside transaction for atomic idempotency
                $this->logCallback($paymentId, $eventId, $eventType, $cleanJson, true, 'PROCESSED');

                $audit = new AuditLogger($this->db);

                if ($eventType === 'PAID') {
                    // Valid on-time payment (O3 + P2)
                    if ($pay['status'] === 'PENDING' && $order['status'] === 'PENDING_PAYMENT' && $paidAt <= $order['expired_at']) {
                        $this->db->query(
                            "UPDATE payments SET status = 'PAID', paid_at = ?, gateway_reference = ?, updated_at = ? WHERE id = ? AND status = 'PENDING'",
                            [$paidAt, $gatewayRef, $nowStr, $paymentId]
                        );
                        $audit->log('PAYMENT_STATUS_CHANGED', 'payment', $paymentId, ['status' => 'PENDING'], ['status' => 'PAID', 'amount' => $pay['amount']], null);

                        (new OrderService($this->db))->transition($orderId, 'PENDING_PAYMENT', 'PAID', null, (string) $event['paid_reason'], ['paid_at' => $paidAt]);
                        (new InventoryService($this->db))->sell($orderId);
                        (new PickupService($this->db))->issue($orderId);

                        return ['code' => 200, 'body' => ['status' => 'ok', 'order_status' => 'PAID']];
                    }

                    // Order still PENDING_PAYMENT, but paid_at > expired_at -> expire first, then P7 late refund
                    if ($pay['status'] === 'PENDING' && $order['status'] === 'PENDING_PAYMENT' && $paidAt > $order['expired_at']) {
                        (new OrderService($this->db))->transition($orderId, 'PENDING_PAYMENT', 'EXPIRED', null, 'Batas waktu pembayaran habis');
                        (new InventoryService($this->db))->release($orderId);

                        $this->db->query(
                            "UPDATE payments SET status = 'REFUND_PENDING', paid_at = ?, gateway_reference = ?, updated_at = ? WHERE id = ? AND status = 'PENDING'",
                            [$paidAt, $gatewayRef, $nowStr, $paymentId]
                        );
                        $audit->log('PAYMENT_STATUS_CHANGED', 'payment', $paymentId, ['status' => 'PENDING'], ['status' => 'REFUND_PENDING', 'amount' => $pay['amount']], null);

                        (new RefundService($this->db))->request($paymentId, $orderId, 'LATE_PAYMENT', 'Pembayaran masuk melewati batas waktu', null);

                        return ['code' => 200, 'body' => ['status' => 'late_payment_refund_pending']];
                    }

                    // Late payment for already ended attempt or expired/cancelled order (P7)
                    if (
                        in_array($pay['status'], ['FAILED', 'EXPIRED', 'CANCELLED'], true)
                        || ($pay['status'] === 'PENDING' && in_array($order['status'], ['EXPIRED', 'CANCELLED'], true))
                    ) {
                        $oldPayStatus = $pay['status'];
                        $this->db->query(
                            "UPDATE payments SET status = 'REFUND_PENDING', paid_at = ?, gateway_reference = ?, updated_at = ? WHERE id = ? AND status = ?",
                            [$paidAt, $gatewayRef, $nowStr, $paymentId, $oldPayStatus]
                        );
                        $audit->log('PAYMENT_STATUS_CHANGED', 'payment', $paymentId, ['status' => $oldPayStatus], ['status' => 'REFUND_PENDING', 'amount' => $pay['amount']], null);

                        (new RefundService($this->db))->request($paymentId, $orderId, 'LATE_PAYMENT', 'Pembayaran terlambat setelah pesanan/percobaan berakhir', null);

                        return ['code' => 200, 'body' => ['status' => 'late_payment_refund_pending']];
                    }

                    throw new AppError('Transisi pembayaran tidak sah', 409);
                }

                // eventType === 'FAILED' (P3)
                if ($pay['status'] === 'PENDING') {
                    $reason = (string) ($event['failure_reason'] ?? 'Pembayaran gagal');
                    $this->db->query(
                        "UPDATE payments SET status = 'FAILED', failure_reason = ?, gateway_reference = ?, updated_at = ? WHERE id = ? AND status = 'PENDING'",
                        [$reason, $gatewayRef, $nowStr, $paymentId]
                    );
                    $audit->log('PAYMENT_STATUS_CHANGED', 'payment', $paymentId, ['status' => 'PENDING'], ['status' => 'FAILED', 'amount' => $pay['amount']], null);

                    return ['code' => 200, 'body' => ['status' => 'failed']];
                }

                throw new AppError('Transisi pembayaran tidak sah', 409);
            });

            return $result;
        } catch (AppError $e) {
            if ($e->getCode() === 409) {
                $this->logCallback($paymentId, 'rejected:' . bin2hex(random_bytes(12)), $eventType, $cleanJson, true, 'INVALID_TRANSITION');
                return ['code' => 409, 'body' => ['message' => $e->getMessage()]];
            }
            throw $e;
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                return ['code' => 200, 'body' => ['status' => 'duplicate', 'message' => 'duplicate']];
            }
            throw $e;
        }
    }

    public function simulate(int $customerId, string $paymentReference, string $action): array
    {
        $row = $this->db->table('payments p')
            ->select('p.*, o.customer_id, o.status AS order_status, o.expired_at AS order_expired_at')
            ->join('orders o', 'o.id = p.order_id')
            ->where('p.payment_reference', $paymentReference)
            ->get()
            ->getRowArray();

        if (! $row || (int) $row['customer_id'] !== $customerId) {
            throw new AppError('Pembayaran tidak ditemukan', 404);
        }

        $orderId = (int) $row['order_id'];
        (new ExpirationService($this->db))->expireOne($orderId);

        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $pay   = $this->db->table('payments')->where('id', (int) $row['id'])->get()->getRowArray();

        if ($order['status'] !== 'PENDING_PAYMENT' || $pay['status'] !== 'PENDING' || now_wib()->toDateTimeString() > $order['expired_at']) {
            throw new AppError('Pembayaran sudah tidak aktif atau melewati batas waktu', 409);
        }

        $actionUpper = strtoupper(trim($action));
        if (! in_array($actionUpper, ['PAY', 'FAIL'], true)) {
            throw new AppError('Aksi simulator harus PAY atau FAIL', 422);
        }

        $payload = [
            'payment_reference' => $paymentReference,
            'event_id'          => 'sim_' . bin2hex(random_bytes(12)),
            'status'            => $actionUpper === 'PAY' ? 'PAID' : 'FAILED',
            'amount'            => (float) $pay['amount'],
            'currency'          => 'IDR',
            'paid_at'           => now_wib()->toDateTimeString(),
        ];

        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $res = $this->handleCallback($raw, $this->signPayload($raw));
        if ($res['code'] >= 400) {
            throw new AppError((string) ($res['body']['message'] ?? 'Gagal memproses pembayaran'), $res['code']);
        }

        return [
            'order'       => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(),
            'payment'     => $this->db->table('payments')->where('id', (int) $pay['id'])->get()->getRowArray(),
            'pickup_code' => $this->db->table('pickup_codes')->where('order_id', $orderId)->get()->getRowArray(),
        ];
    }

    public function newAttempt(int $customerId, string $orderCode): array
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

        $activeMethod = $this->config->activeMethod();

        $created = $this->transactional(function () use ($orderId, $customerId, $activeMethod): array {
            $order  = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();
            $nowStr = now_wib()->toDateTimeString();

            if ($order['status'] !== 'PENDING_PAYMENT' || $nowStr >= $order['expired_at']) {
                throw new AppError('Pesanan tidak dapat membuat percobaan pembayaran baru', 409);
            }

            $payments = $this->db->table('payments')
                ->where('order_id', $orderId)
                ->orderBy('attempt_no', 'DESC')
                ->get()
                ->getResultArray();

            foreach ($payments as $p) {
                if (in_array($p['status'], ['PENDING', 'PAID'], true)) {
                    throw new AppError('Masih ada percobaan pembayaran yang aktif', 409);
                }
            }

            $latest = $payments[0] ?? null;
            if (! $latest || $latest['status'] !== 'FAILED') {
                throw new AppError('Percobaan baru hanya bisa dibuat setelah pembayaran gagal', 409);
            }

            $attemptNo = (int) $latest['attempt_no'] + 1;
            $ref       = 'PAY-' . strtoupper(bin2hex(random_bytes(8)));

            $this->db->table('payments')->insert([
                'order_id'          => $orderId,
                'attempt_no'        => $attemptNo,
                'payment_reference' => $ref,
                'method'            => $activeMethod,
                'amount'            => $order['total_amount'],
                'status'            => 'PENDING',
                'expires_at'        => $order['expired_at'],
                'created_at'        => $nowStr,
                'updated_at'        => $nowStr,
            ]);
            $newId = (int) $this->db->insertID();

            (new AuditLogger($this->db))->log('PAYMENT_STATUS_CHANGED', 'payment', $newId, null, ['status' => 'PENDING', 'amount' => $order['total_amount']], $customerId);

            return [
                'order'   => $order,
                'payment' => $this->db->table('payments')->where('id', $newId)->get()->getRowArray(),
                'items'   => $this->db->table('order_items')->where('order_id', $orderId)->get()->getResultArray(),
            ];
        });

        $payment = $created['payment'];
        if ($activeMethod === 'XENDIT') {
            try {
                $payment = $this->attachXenditInvoice($created['order'], $payment, $created['items']);
            } catch (Throwable $e) {
                $this->db->table('payments')->where('id', (int) $payment['id'])->update([
                    'status'         => 'FAILED',
                    'failure_reason' => mb_substr($e->getMessage(), 0, 250),
                    'updated_at'     => now_wib()->toDateTimeString(),
                ]);
                throw $e;
            }
        }

        return $payment;
    }

    public function confirmCash(int $merchantId, int $orderId, int $actorId): array
    {
        $order = $this->db->table('orders')
            ->where('id', $orderId)
            ->where('merchant_id', $merchantId)
            ->get()
            ->getRowArray();

        if (! $order) {
            throw new AppError('Pesanan tidak ditemukan', 404);
        }

        (new ExpirationService($this->db))->expireOne($orderId);

        $order  = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        $nowStr = now_wib()->toDateTimeString();

        if ($order['status'] === 'EXPIRED' || $nowStr > $order['expired_at']) {
            throw new AppError('Batas waktu bayar telah terlewati', 409);
        }

        if ($order['status'] !== 'PENDING_CASH_CONFIRMATION') {
            throw new AppError('Pesanan tidak menunggu konfirmasi tunai', 409);
        }

        return $this->transactional(function () use ($orderId, $actorId, $nowStr): array {
            $order = $this->db->query('SELECT * FROM orders WHERE id = ? FOR UPDATE', [$orderId])->getRowArray();
            if ($order['status'] !== 'PENDING_CASH_CONFIRMATION') {
                throw new AppError('Status pesanan sudah berubah', 409);
            }

            $pay = $this->db->table('payments')
                ->where('order_id', $orderId)
                ->where('method', 'CASH')
                ->where('status', 'PENDING')
                ->get()
                ->getRowArray();

            if (! $pay) {
                throw new AppError('Pembayaran tunai PENDING tidak ditemukan', 409);
            }

            $this->db->query(
                "UPDATE payments SET status = 'PAID', paid_at = ?, confirmed_by = ?, updated_at = ? WHERE id = ? AND status = 'PENDING'",
                [$nowStr, $actorId, $nowStr, (int) $pay['id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Status pembayaran sudah berubah', 409);
            }

            (new AuditLogger($this->db))->log('PAYMENT_STATUS_CHANGED', 'payment', (int) $pay['id'], ['status' => 'PENDING'], ['status' => 'PAID', 'amount' => $pay['amount']], $actorId);
            (new OrderService($this->db))->transition($orderId, 'PENDING_CASH_CONFIRMATION', 'PAID', $actorId, 'Pembayaran tunai dikonfirmasi', ['paid_at' => $nowStr]);
            (new InventoryService($this->db))->sell($orderId);
            (new PickupService($this->db))->issue($orderId);

            return [
                'order'       => $this->db->table('orders')->where('id', $orderId)->get()->getRowArray(),
                'payment'     => $this->db->table('payments')->where('id', (int) $pay['id'])->get()->getRowArray(),
                'pickup_code' => $this->db->table('pickup_codes')->where('order_id', $orderId)->get()->getRowArray(),
            ];
        });
    }

    private function logCallback(?int $paymentId, string $eventId, string $eventType, string $payloadJson, bool $sigValid, string $result): void
    {
        $this->db->table('payment_logs')->insert([
            'payment_id'       => $paymentId,
            'gateway_event_id' => $eventId,
            'event_type'       => $eventType,
            'payload'          => $payloadJson,
            'signature_valid'  => $sigValid ? 1 : 0,
            'result'           => $result,
            'created_at'       => now_wib()->toDateTimeString(),
        ]);
    }
}
