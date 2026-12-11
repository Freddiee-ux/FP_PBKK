<?php

namespace App\Services;

use App\Exceptions\AppError;

class InventoryService extends BaseService
{
    /**
     * Create today's inventory rows idempotently from menus.default_daily_stock.
     */
    public function ensureDay(?int $merchantId = null, ?string $stockDate = null): void
    {
        $now       = now_wib();
        $date      = $stockDate ?? $now->toDateString();
        $timestamp = $now->toDateTimeString();

        $sql    = 'INSERT INTO menu_inventory_daily (menu_id, stock_date, daily_stock, reserved_qty, sold_qty, waste_qty, created_at, updated_at) '
                . 'SELECT menus.id, ?, COALESCE(menus.default_daily_stock, 0), 0, 0, 0, ?, ? '
                . 'FROM menus WHERE menus.archived_at IS NULL';
        $params = [$date, $timestamp, $timestamp];

        if ($merchantId !== null) {
            $sql     .= ' AND menus.merchant_id = ?';
            $params[] = $merchantId;
        }

        $sql .= ' ON DUPLICATE KEY UPDATE daily_stock = menu_inventory_daily.daily_stock';

        $this->db->query($sql, $params);
    }

    /**
     * @param list<int> $menuIds
     * @return array<int, int> menu_id => remaining_qty
     */
    public function available(array $menuIds, ?string $stockDate = null): array
    {
        if ($menuIds === []) {
            return [];
        }

        $date = $stockDate ?? now_wib()->toDateString();
        $rows = $this->db->table('menu_inventory_daily')
            ->select('menu_id, daily_stock, reserved_qty, sold_qty, waste_qty')
            ->whereIn('menu_id', $menuIds)
            ->where('stock_date', $date)
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['menu_id']] = max(
                0,
                (int) $r['daily_stock'] - (int) $r['reserved_qty'] - (int) $r['sold_qty'] - (int) $r['waste_qty']
            );
        }

        return $map;
    }

    /**
     * List today's inventory rows for a merchant.
     *
     * @return list<array<string, mixed>>
     */
    public function listForMerchant(int $merchantId, ?string $stockDate = null): array
    {
        $date = $stockDate ?? now_wib()->toDateString();
        $this->ensureDay($merchantId, $date);

        $rows = $this->db->table('menu_inventory_daily mid')
            ->select('mid.*, m.name AS menu_name, m.price, m.is_active')
            ->join('menus m', 'm.id = mid.menu_id')
            ->where('m.merchant_id', $merchantId)
            ->where('m.archived_at', null)
            ->where('mid.stock_date', $date)
            ->orderBy('m.id', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as &$r) {
            $r['remaining_qty'] = (int) $r['daily_stock'] - (int) $r['reserved_qty'] - (int) $r['sold_qty'] - (int) $r['waste_qty'];
            $r['is_sold_out']   = $r['remaining_qty'] <= 0;
        }

        return $rows;
    }

    /**
     * Adjust today's daily_stock for a menu owned by $merchantId.
     */
    public function adjust(int $merchantId, int $menuId, int $newDailyStock, int $actorId): array
    {
        if ($newDailyStock < 0) {
            throw new AppError('Stok harian tidak boleh negatif', 422);
        }

        $today = now_wib()->toDateString();

        return $this->transactional(function () use ($merchantId, $menuId, $newDailyStock, $actorId, $today): array {
            $menu = $this->db->table('menus')
                ->where('id', $menuId)
                ->where('merchant_id', $merchantId)
                ->where('archived_at', null)
                ->get()
                ->getRowArray();

            if (! $menu) {
                throw new AppError('Menu tidak ditemukan', 404);
            }

            $this->ensureDay($merchantId, $today);

            $before = $this->db->table('menu_inventory_daily')
                ->where('menu_id', $menuId)
                ->where('stock_date', $today)
                ->get()
                ->getRowArray();

            $this->db->query(
                'UPDATE menu_inventory_daily SET daily_stock = ?, updated_at = ? '
                . 'WHERE id = ? AND (reserved_qty + sold_qty + waste_qty) <= ?',
                [$newDailyStock, now_wib()->toDateTimeString(), (int) $before['id'], $newDailyStock]
            );

            if ($this->db->affectedRows() !== 1) {
                throw new AppError('Stok tidak boleh di bawah porsi yang sudah dipakai', 422);
            }

            (new AuditLogger($this->db))->log(
                'INVENTORY_ADJUSTED',
                'menu_inventory_daily',
                (int) $before['id'],
                ['daily_stock' => (int) $before['daily_stock']],
                ['daily_stock' => $newDailyStock],
                $actorId
            );

            $after                  = $this->db->table('menu_inventory_daily')->where('id', $before['id'])->get()->getRowArray();
            $after['remaining_qty'] = (int) $after['daily_stock'] - (int) $after['reserved_qty'] - (int) $after['sold_qty'] - (int) $after['waste_qty'];
            $after['is_sold_out']   = $after['remaining_qty'] <= 0;

            return $after;
        });
    }
}
