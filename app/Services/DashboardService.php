<?php

namespace App\Services;

class DashboardService extends BaseService
{
    public const REVENUE_STATUSES = ['PAID', 'PROCESSING', 'READY', 'COMPLETED', 'NOT_COLLECTED'];
    public const ACTIVE_STATUSES  = [
        'PENDING_PAYMENT',
        'PENDING_CASH_CONFIRMATION',
        'PAID',
        'PROCESSING',
        'READY',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forMerchant(int $merchantId): array
    {
        $now        = now_wib();
        $today      = $now->toDateString();
        $todayStart = $today . ' 00:00:00';
        $todayEnd   = $today . ' 23:59:59';

        (new InventoryService($this->db))->ensureDay($merchantId, $today);

        $revRow = $this->db->table('orders')
            ->select('COALESCE(SUM(total_amount), 0) AS revenue')
            ->where('merchant_id', $merchantId)
            ->whereIn('status', self::REVENUE_STATUSES)
            ->where('paid_at >=', $todayStart)
            ->where('paid_at <=', $todayEnd)
            ->get()
            ->getRowArray();

        $activeMap = $this->activeOrdersMap($merchantId);

        $topMenus = $this->db->table('order_items oi')
            ->select('oi.menu_id, oi.menu_name, SUM(oi.quantity) AS qty_sold, SUM(oi.line_total) AS revenue')
            ->join('orders o', 'o.id = oi.order_id')
            ->where('o.merchant_id', $merchantId)
            ->whereIn('o.status', self::REVENUE_STATUSES)
            ->where('o.paid_at >=', $todayStart)
            ->where('o.paid_at <=', $todayEnd)
            ->groupBy(['oi.menu_id', 'oi.menu_name'])
            ->orderBy('qty_sold', 'DESC')
            ->orderBy('revenue', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        foreach ($topMenus as &$tm) {
            $tm['menu_id']  = (int) $tm['menu_id'];
            $tm['qty_sold'] = (int) $tm['qty_sold'];
            $tm['revenue']  = (float) $tm['revenue'];
        }

        $lowStock = $this->db->table('menus m')
            ->select('m.id AS menu_id, m.name, inv.daily_stock, inv.reserved_qty, inv.sold_qty, inv.waste_qty, '
                . '(CAST(inv.daily_stock AS SIGNED) - CAST(inv.reserved_qty AS SIGNED) - CAST(inv.sold_qty AS SIGNED) - CAST(inv.waste_qty AS SIGNED)) AS remaining_qty')
            ->join('menu_inventory_daily inv', 'inv.menu_id = m.id AND inv.stock_date = ' . $this->db->escape($today))
            ->where('m.merchant_id', $merchantId)
            ->where('m.is_active', 1)
            ->where('m.archived_at', null)
            ->where('(CAST(inv.daily_stock AS SIGNED) - CAST(inv.reserved_qty AS SIGNED) - CAST(inv.sold_qty AS SIGNED) - CAST(inv.waste_qty AS SIGNED)) <=', 5, false)
            ->orderBy('remaining_qty', 'ASC')
            ->orderBy('m.name', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($lowStock as &$ls) {
            $ls['menu_id']       = (int) $ls['menu_id'];
            $ls['daily_stock']   = (int) $ls['daily_stock'];
            $ls['reserved_qty']  = (int) $ls['reserved_qty'];
            $ls['sold_qty']      = (int) $ls['sold_qty'];
            $ls['waste_qty']     = (int) $ls['waste_qty'];
            $ls['remaining_qty'] = (int) $ls['remaining_qty'];
        }

        $pendingCashRefunds = (int) $this->db->table('refunds r')
            ->join('orders o', 'o.id = r.order_id')
            ->join('payments p', 'p.id = r.payment_id')
            ->where('o.merchant_id', $merchantId)
            ->where('p.method', 'CASH')
            ->where('r.status', 'PENDING')
            ->countAllResults();

        return [
            'date'                    => $today,
            'today_revenue'           => (float) ($revRow['revenue'] ?? 0),
            'active_orders_by_status' => $activeMap,
            'active_orders_total'     => array_sum($activeMap),
            'top_menus_today'         => $topMenus,
            'low_stock_menus'         => $lowStock,
            'pending_cash_refunds'    => $pendingCashRefunds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forAdmin(): array
    {
        $now        = now_wib();
        $today      = $now->toDateString();
        $todayStart = $today . ' 00:00:00';
        $todayEnd   = $today . ' 23:59:59';
        $monthStart = $now->format('Y-m-01') . ' 00:00:00';
        $monthEnd   = $now->format('Y-m-t') . ' 23:59:59';

        $todayRow = $this->db->table('orders')
            ->select('COALESCE(SUM(total_amount), 0) AS revenue')
            ->whereIn('status', self::REVENUE_STATUSES)
            ->where('paid_at >=', $todayStart)
            ->where('paid_at <=', $todayEnd)
            ->get()
            ->getRowArray();

        $monthRow = $this->db->table('orders')
            ->select('COALESCE(SUM(total_amount), 0) AS revenue')
            ->whereIn('status', self::REVENUE_STATUSES)
            ->where('paid_at >=', $monthStart)
            ->where('paid_at <=', $monthEnd)
            ->get()
            ->getRowArray();

        $activeMap = $this->activeOrdersMap(null);

        $topTenants = $this->db->table('orders o')
            ->select('o.merchant_id, m.name AS merchant_name, COUNT(o.id) AS order_count, SUM(o.total_amount) AS revenue')
            ->join('merchants m', 'm.id = o.merchant_id')
            ->whereIn('o.status', self::REVENUE_STATUSES)
            ->where('o.paid_at >=', $monthStart)
            ->where('o.paid_at <=', $monthEnd)
            ->groupBy(['o.merchant_id', 'm.name'])
            ->orderBy('revenue', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        foreach ($topTenants as &$tt) {
            $tt['merchant_id'] = (int) $tt['merchant_id'];
            $tt['order_count'] = (int) $tt['order_count'];
            $tt['revenue']     = (float) $tt['revenue'];
        }

        $pendingOnlineRefunds = (int) $this->db->table('refunds r')
            ->join('payments p', 'p.id = r.payment_id')
            ->where('p.method !=', 'CASH')
            ->where('r.status', 'PENDING')
            ->countAllResults();

        return [
            'date'                    => $today,
            'today_revenue'           => (float) ($todayRow['revenue'] ?? 0),
            'month_revenue'           => (float) ($monthRow['revenue'] ?? 0),
            'active_orders_by_status' => $activeMap,
            'active_orders_total'     => array_sum($activeMap),
            'top_tenants'             => $topTenants,
            'pending_online_refunds'  => $pendingOnlineRefunds,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function activeOrdersMap(?int $merchantId): array
    {
        $map = array_fill_keys(self::ACTIVE_STATUSES, 0);

        $builder = $this->db->table('orders')
            ->select('status, COUNT(*) AS cnt')
            ->whereIn('status', self::ACTIVE_STATUSES);

        if ($merchantId !== null) {
            $builder->where('merchant_id', $merchantId);
        }

        $rows = $builder->groupBy('status')->get()->getResultArray();
        foreach ($rows as $r) {
            if (isset($map[$r['status']])) {
                $map[$r['status']] = (int) $r['cnt'];
            }
        }

        return $map;
    }
}
