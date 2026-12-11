<?php

namespace App\Services;

use App\Exceptions\AppError;

class RefundService extends BaseService
{
    public function request(int $paymentId, int $orderId, string $reasonType, ?string $reasonNote, ?int $actorId = null): int
    {
        $payment = $this->db->table('payments')->where('id', $paymentId)->get()->getRowArray();
        if (! $payment) {
            throw new \RuntimeException('Payment not found for refund request');
        }

        $now = now_wib()->toDateTimeString();
        $this->db->table('refunds')->insert([
            'payment_id'    => $paymentId,
            'order_id'      => $orderId,
            'amount'        => $payment['amount'],
            'reason_type'   => $reasonType,
            'reason_note'   => $reasonNote,
            'status'        => 'PENDING',
            'attempt_count' => 1,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $refundId = (int) $this->db->insertID();

        (new AuditLogger($this->db))->log(
            'REFUND_REQUESTED',
            'refund',
            $refundId,
            null,
            ['status' => 'PENDING', 'reason_type' => $reasonType, 'amount' => $payment['amount']],
            $actorId
        );

        return $refundId;
    }

    public function listForAdmin(): array
    {
        return $this->db->table('refunds r')
            ->select('r.*, p.method AS payment_method, o.order_code, o.merchant_id')
            ->join('payments p', 'p.id = r.payment_id')
            ->join('orders o', 'o.id = r.order_id')
            ->where('p.method', 'SIMULATOR')
            ->orderBy('r.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function listForMerchant(int $merchantId): array
    {
        return $this->db->table('refunds r')
            ->select('r.*, p.method AS payment_method, o.order_code, o.merchant_id')
            ->join('payments p', 'p.id = r.payment_id')
            ->join('orders o', 'o.id = r.order_id')
            ->where('o.merchant_id', $merchantId)
            ->where('p.method', 'CASH')
            ->orderBy('r.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function process(int $refundId, int $actorId, string $actorRole, ?int $actorMerchantId): array
    {
        $row = $this->loadAuthorized($refundId, $actorRole, $actorMerchantId);
        $now = now_wib()->toDateTimeString();
        $ref = 'RF-' . strtoupper(bin2hex(random_bytes(6)));

        return $this->transactional(function () use ($row, $refundId, $actorId, $now, $ref): array {
            $this->db->query(
                "UPDATE refunds SET status = 'REFUNDED', refund_reference = ?, processed_by = ?, processed_at = ?, failure_reason = NULL, updated_at = ? "
                . "WHERE id = ? AND status = 'PENDING'",
                [$ref, $actorId, $now, $now, $refundId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Refund tidak dalam status menunggu proses', 409);
            }

            $this->db->query(
                "UPDATE payments SET status = 'REFUNDED', updated_at = ? WHERE id = ? AND status = 'REFUND_PENDING'",
                [$now, (int) $row['payment_id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Status pembayaran tidak sesuai untuk refund', 409);
            }

            $audit = new AuditLogger($this->db);
            $audit->log('REFUND_PROCESSED', 'refund', $refundId, ['status' => 'PENDING'], ['status' => 'REFUNDED', 'refund_reference' => $ref], $actorId);
            $audit->log('PAYMENT_STATUS_CHANGED', 'payment', (int) $row['payment_id'], ['status' => 'REFUND_PENDING'], ['status' => 'REFUNDED', 'amount' => $row['amount']], $actorId);

            return $this->db->table('refunds')->where('id', $refundId)->get()->getRowArray();
        });
    }

    public function markFailed(int $refundId, string $reason, int $actorId, string $actorRole, ?int $actorMerchantId): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AppError('Alasan gagal refund wajib diisi', 422);
        }

        $row = $this->loadAuthorized($refundId, $actorRole, $actorMerchantId);
        $now = now_wib()->toDateTimeString();

        return $this->transactional(function () use ($row, $refundId, $reason, $actorId, $now): array {
            $this->db->query(
                "UPDATE refunds SET status = 'FAILED', failure_reason = ?, processed_by = ?, processed_at = ?, updated_at = ? "
                . "WHERE id = ? AND status = 'PENDING'",
                [$reason, $actorId, $now, $now, $refundId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Refund tidak dalam status menunggu proses', 409);
            }

            $this->db->query(
                "UPDATE payments SET status = 'REFUND_FAILED', updated_at = ? WHERE id = ? AND status = 'REFUND_PENDING'",
                [$now, (int) $row['payment_id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Status pembayaran tidak sesuai untuk refund', 409);
            }

            $audit = new AuditLogger($this->db);
            $audit->log('REFUND_FAILED', 'refund', $refundId, ['status' => 'PENDING'], ['status' => 'FAILED', 'failure_reason' => $reason], $actorId);
            $audit->log('PAYMENT_STATUS_CHANGED', 'payment', (int) $row['payment_id'], ['status' => 'REFUND_PENDING'], ['status' => 'REFUND_FAILED', 'amount' => $row['amount']], $actorId);

            return $this->db->table('refunds')->where('id', $refundId)->get()->getRowArray();
        });
    }

    public function retry(int $refundId, int $actorId, string $actorRole, ?int $actorMerchantId): array
    {
        $row = $this->loadAuthorized($refundId, $actorRole, $actorMerchantId);
        $now = now_wib()->toDateTimeString();

        return $this->transactional(function () use ($row, $refundId, $actorId, $now): array {
            $this->db->query(
                "UPDATE refunds SET status = 'PENDING', attempt_count = attempt_count + 1, updated_at = ? "
                . "WHERE id = ? AND status = 'FAILED'",
                [$now, $refundId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Hanya refund gagal yang bisa dicoba lagi', 409);
            }

            $this->db->query(
                "UPDATE payments SET status = 'REFUND_PENDING', updated_at = ? WHERE id = ? AND status = 'REFUND_FAILED'",
                [$now, (int) $row['payment_id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Status pembayaran tidak sesuai untuk coba lagi refund', 409);
            }

            $audit = new AuditLogger($this->db);
            $audit->log('REFUND_REQUESTED', 'refund', $refundId, ['status' => 'FAILED'], ['status' => 'PENDING', 'attempt_count' => (int) $row['attempt_count'] + 1], $actorId);
            $audit->log('PAYMENT_STATUS_CHANGED', 'payment', (int) $row['payment_id'], ['status' => 'REFUND_FAILED'], ['status' => 'REFUND_PENDING', 'amount' => $row['amount']], $actorId);

            return $this->db->table('refunds')->where('id', $refundId)->get()->getRowArray();
        });
    }

    private function loadAuthorized(int $refundId, string $actorRole, ?int $actorMerchantId): array
    {
        $row = $this->db->table('refunds r')
            ->select('r.*, p.method AS payment_method, o.merchant_id')
            ->join('payments p', 'p.id = r.payment_id')
            ->join('orders o', 'o.id = r.order_id')
            ->where('r.id', $refundId)
            ->get()
            ->getRowArray();

        if (! $row) {
            throw new AppError('Refund tidak ditemukan', 404);
        }

        if ($actorRole === 'SUPER_ADMIN') {
            if ($row['payment_method'] === 'CASH') {
                throw new AppError('Super Admin tidak memproses refund tunai', 403);
            }
            return $row;
        }

        if (in_array($actorRole, ['MERCHANT', 'STAFF'], true)) {
            if ((int) $row['merchant_id'] !== (int) $actorMerchantId) {
                throw new AppError('Refund tidak ditemukan', 404);
            }
            if ($row['payment_method'] === 'SIMULATOR') {
                throw new AppError('Refund pembayaran online hanya diproses oleh Super Admin', 403);
            }
            return $row;
        }

        throw new AppError('Akses ditolak', 403);
    }
}
