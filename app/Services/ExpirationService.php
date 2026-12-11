<?php

namespace App\Services;

class ExpirationService extends BaseService
{
    public function expireOne(int $orderId): bool
    {
        $order = $this->db->table('orders')->where('id', $orderId)->get()->getRowArray();
        if (! $order) {
            return false;
        }

        $now    = now_wib();
        $nowStr = $now->toDateTimeString();

        if (
            in_array($order['status'], ['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION'], true)
            && $order['expired_at'] < $nowStr
        ) {
            $oldStatus = $order['status'];

            return $this->transactional(function () use ($orderId, $oldStatus, $nowStr): bool {
                $this->db->query(
                    "UPDATE orders SET status = 'EXPIRED', updated_at = ? "
                    . "WHERE id = ? AND status IN ('PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION') AND expired_at < ?",
                    [$nowStr, $orderId, $nowStr]
                );

                if ($this->db->affectedRows() !== 1) {
                    return false;
                }

                (new InventoryService($this->db))->release($orderId);

                $pendingPayments = $this->db->table('payments')
                    ->where('order_id', $orderId)
                    ->where('status', 'PENDING')
                    ->get()
                    ->getResultArray();

                $audit = new AuditLogger($this->db);
                foreach ($pendingPayments as $p) {
                    $this->db->query(
                        "UPDATE payments SET status = 'EXPIRED', updated_at = ? WHERE id = ? AND status = 'PENDING'",
                        [$nowStr, (int) $p['id']]
                    );
                    if ($this->db->affectedRows() === 1) {
                        $audit->log(
                            'PAYMENT_STATUS_CHANGED',
                            'payment',
                            (int) $p['id'],
                            ['status' => 'PENDING'],
                            ['status' => 'EXPIRED', 'amount' => $p['amount']],
                            null
                        );
                    }
                }

                $this->db->table('order_status_history')->insert([
                    'order_id'      => $orderId,
                    'from_status'   => $oldStatus,
                    'to_status'     => 'EXPIRED',
                    'actor_user_id' => null,
                    'reason'        => 'Batas waktu pembayaran habis',
                    'created_at'    => $nowStr,
                ]);

                $audit->log(
                    'ORDER_STATUS_CHANGED',
                    'order',
                    $orderId,
                    ['status' => $oldStatus],
                    ['status' => 'EXPIRED', 'reason' => 'Batas waktu pembayaran habis'],
                    null
                );

                return true;
            });
        }

        $notCollectedMinutes = (int) setting('not_collected_minutes', 60);
        $cutoff              = $now->subMinutes($notCollectedMinutes)->toDateTimeString();

        if ($order['status'] === 'READY' && $order['ready_at'] !== null && $order['ready_at'] < $cutoff) {
            return $this->transactional(function () use ($orderId, $nowStr, $cutoff): bool {
                $this->db->query(
                    "UPDATE orders SET status = 'NOT_COLLECTED', updated_at = ? "
                    . "WHERE id = ? AND status = 'READY' AND ready_at < ?",
                    [$nowStr, $orderId, $cutoff]
                );

                if ($this->db->affectedRows() !== 1) {
                    return false;
                }

                (new PickupService($this->db))->voidForOrder($orderId);

                $this->db->table('order_status_history')->insert([
                    'order_id'      => $orderId,
                    'from_status'   => 'READY',
                    'to_status'     => 'NOT_COLLECTED',
                    'actor_user_id' => null,
                    'reason'        => 'Tidak diambil melewati batas waktu',
                    'created_at'    => $nowStr,
                ]);

                (new AuditLogger($this->db))->log(
                    'ORDER_STATUS_CHANGED',
                    'order',
                    $orderId,
                    ['status' => 'READY'],
                    ['status' => 'NOT_COLLECTED', 'reason' => 'Tidak diambil melewati batas waktu'],
                    null
                );

                return true;
            });
        }

        return false;
    }

    public function sweep(bool $force = false, int $limit = 50): int
    {
        $now    = now_wib();
        $nowStr = $now->toDateTimeString();

        if (! $force) {
            $lockCutoff = $now->subSeconds(60)->toDateTimeString();
            $this->db->query(
                "UPDATE system_settings SET value = ?, updated_at = ? WHERE setting_key = 'expiration_last_run_at' AND value < ?",
                [$nowStr, $nowStr, $lockCutoff]
            );
            if ($this->db->affectedRows() !== 1) {
                return 0;
            }
        }

        $processed = 0;

        $pendingBuilder = $this->db->table('orders')
            ->select('id')
            ->whereIn('status', ['PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION'])
            ->where('expired_at <', $nowStr)
            ->orderBy('expired_at', 'ASC');
        if ($limit > 0) {
            $pendingBuilder->limit($limit);
        }

        foreach ($pendingBuilder->get()->getResultArray() as $row) {
            if ($this->expireOne((int) $row['id'])) {
                $processed++;
            }
        }

        $cutoff = $now->subMinutes((int) setting('not_collected_minutes', 60))->toDateTimeString();
        $readyBuilder = $this->db->table('orders')
            ->select('id')
            ->where('status', 'READY')
            ->where('ready_at <', $cutoff)
            ->orderBy('ready_at', 'ASC');
        if ($limit > 0) {
            $readyBuilder->limit($limit);
        }

        foreach ($readyBuilder->get()->getResultArray() as $row) {
            if ($this->expireOne((int) $row['id'])) {
                $processed++;
            }
        }

        return $processed;
    }
}
