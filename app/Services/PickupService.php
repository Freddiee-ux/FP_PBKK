<?php

namespace App\Services;

use App\Exceptions\AppError;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class PickupService extends BaseService
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function issue(int $orderId): array
    {
        $existing = $this->db->table('pickup_codes')->where('order_id', $orderId)->get()->getRowArray();
        if ($existing) {
            return $existing;
        }

        $now     = now_wib()->toDateTimeString();
        $qrToken = bin2hex(random_bytes(32));
        $code    = $this->generateUniqueCode();

        $this->db->table('pickup_codes')->insert([
            'order_id'   => $orderId,
            'code'       => $code,
            'qr_token'   => $qrToken,
            'status'     => 'VALID',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->db->table('pickup_codes')->where('order_id', $orderId)->get()->getRowArray();
    }

    public function voidForOrder(int $orderId): void
    {
        $this->db->query(
            "UPDATE pickup_codes SET status = 'VOID', updated_at = ? WHERE order_id = ? AND status = 'VALID'",
            [now_wib()->toDateTimeString(), $orderId]
        );
    }

    public function redeem(int $merchantId, string $rawInput, int $actorId): array
    {
        $throttler = service('throttler');
        if ($throttler->check('pickup_' . $actorId, 10, MINUTE) === false) {
            throw new AppError('Terlalu banyak percobaan validasi kode', 429);
        }

        $input = trim($rawInput);
        if ($input === '') {
            throw new AppError('Kode ambil wajib diisi', 422);
        }

        $audit = new AuditLogger($this->db);

        $row = $this->db->table('pickup_codes pc')
            ->select('pc.*, o.merchant_id, o.status AS order_status')
            ->join('orders o', 'o.id = pc.order_id')
            ->groupStart()
                ->where('pc.code', strtoupper($input))
                ->orWhere('pc.qr_token', $input)
            ->groupEnd()
            ->get()
            ->getRowArray();

        if (! $row || (int) $row['merchant_id'] !== $merchantId) {
            $audit->log('PICKUP_VALIDATION_FAILED', 'pickup_code', (int) ($row['id'] ?? 0), null, ['reason' => 'not_found'], $actorId);
            throw new AppError('Kode tidak ditemukan', 404);
        }

        $orderId = (int) $row['order_id'];
        (new ExpirationService($this->db))->expireOne($orderId);

        $pc    = $this->db->table('pickup_codes')->where('id', (int) $row['id'])->get()->getRowArray();
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();

        if ($pc['status'] === 'USED') {
            $audit->log('PICKUP_VALIDATION_FAILED', 'pickup_code', (int) $pc['id'], null, ['order_id' => $orderId, 'reason' => 'already_used'], $actorId);
            throw new AppError('Kode sudah dipakai', 409);
        }

        if (in_array($order['status'], ['PAID', 'PROCESSING'], true)) {
            $audit->log('PICKUP_VALIDATION_FAILED', 'pickup_code', (int) $pc['id'], null, ['order_id' => $orderId, 'reason' => 'not_ready'], $actorId);
            throw new AppError('Pesanan belum siap', 409);
        }

        if ($order['status'] !== 'READY' || $pc['status'] !== 'VALID') {
            $audit->log('PICKUP_VALIDATION_FAILED', 'pickup_code', (int) $pc['id'], null, ['order_id' => $orderId, 'reason' => 'void_or_invalid'], $actorId);
            throw new AppError('Kode tidak berlaku', 409);
        }

        $nowStr = now_wib()->toDateTimeString();

        return $this->transactional(function () use ($pc, $orderId, $actorId, $nowStr, $audit): array {
            $this->db->query(
                "UPDATE pickup_codes SET status = 'USED', used_at = ?, used_by = ?, updated_at = ? "
                . "WHERE id = ? AND status = 'VALID'",
                [$nowStr, $actorId, $nowStr, (int) $pc['id']]
            );

            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Kode sudah dipakai', 409);
            }

            (new OrderService($this->db))->transition(
                $orderId,
                'READY',
                'COMPLETED',
                $actorId,
                'Kode ambil tervalidasi',
                ['completed_at' => $nowStr]
            );

            $audit->log('PICKUP_REDEEMED', 'pickup_code', (int) $pc['id'], ['status' => 'VALID'], ['status' => 'USED', 'order_id' => $orderId], $actorId);

            return $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        });
    }

    public function qrSvg(string $qrToken): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64'    => false,
        ]);

        return (string) (new QRCode($options))->render($qrToken);
    }

    private function generateUniqueCode(): string
    {
        $len = strlen(self::ALPHABET);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, $len - 1)];
            }
            if ($this->db->table('pickup_codes')->where('code', $code)->countAllResults() === 0) {
                return $code;
            }
        }

        throw new \RuntimeException('Failed to generate unique pickup code');
    }
}
