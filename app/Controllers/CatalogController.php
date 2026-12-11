<?php

namespace App\Controllers;

use App\Exceptions\AppError;
use App\Services\ExpirationService;
use App\Services\InventoryService;
use CodeIgniter\HTTP\ResponseInterface;

class CatalogController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(function () {
            (new ExpirationService())->sweep();
            (new InventoryService())->ensureDay();

            $db        = db_connect();
            $now       = now_wib();
            $today     = $now->toDateString();
            $dayOfWeek = (int) $now->format('w');
            $timeStr   = $now->format('H:i:s');

            $q        = trim((string) $this->request->getGet('q'));
            $category = trim((string) $this->request->getGet('category'));

            $merchants = $db->table('merchants')
                ->where('status', 'ACTIVE')
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();

            $hoursRows = $db->table('merchant_hours')
                ->where('day_of_week', $dayOfWeek)
                ->get()
                ->getResultArray();
            $hoursByMerchant = [];
            foreach ($hoursRows as $h) {
                $hoursByMerchant[(int) $h['merchant_id']] = $h;
            }

            foreach ($merchants as &$m) {
                $h                  = $hoursByMerchant[(int) $m['id']] ?? null;
                $m['currently_open'] = (int) $m['is_open'] === 1
                    && $h !== null
                    && $timeStr >= $h['open_time']
                    && $timeStr < $h['close_time'];
                $m['today_hours'] = $h;
            }
            unset($m);

            $menuBuilder = $db->table('menus m')
                ->select('m.*, mc.name AS merchant_name, mc.slug AS merchant_slug, c.name AS category_name, c.slug AS category_slug, mid.daily_stock, mid.reserved_qty, mid.sold_qty, mid.waste_qty')
                ->join('merchants mc', 'mc.id = m.merchant_id')
                ->join('menu_categories c', 'c.id = m.category_id')
                ->join('menu_inventory_daily mid', 'mid.menu_id = m.id AND mid.stock_date = ' . $db->escape($today), 'left')
                ->where('mc.status', 'ACTIVE')
                ->where('m.is_active', 1)
                ->where('m.archived_at', null);

            if ($q !== '') {
                $menuBuilder->like('m.name', $q);
            }
            if ($category !== '') {
                $menuBuilder->where('c.slug', $category);
            }

            $menus = $menuBuilder->orderBy('c.sort_order', 'ASC')->orderBy('m.name', 'ASC')->get()->getResultArray();
            foreach ($menus as &$menu) {
                $remaining            = max(0, (int) ($menu['daily_stock'] ?? 0) - (int) ($menu['reserved_qty'] ?? 0) - (int) ($menu['sold_qty'] ?? 0) - (int) ($menu['waste_qty'] ?? 0));
                $menu['remaining_qty'] = $remaining;
                $menu['is_sold_out']   = $remaining <= 0;
            }
            unset($menu);

            $categories = $db->table('menu_categories')
                ->select('id, name, slug, sort_order')
                ->orderBy('sort_order', 'ASC')
                ->orderBy('name', 'ASC')
                ->get()
                ->getResultArray();

            return $this->respond([
                'tenants'    => $merchants,
                'menus'      => $menus,
                'categories' => $categories,
            ]);
        });
    }

    public function show(string $slug): ResponseInterface
    {
        return $this->run(function () use ($slug) {
            (new ExpirationService())->sweep();

            $db       = db_connect();
            $merchant = $db->table('merchants')
                ->where('slug', $slug)
                ->where('status', 'ACTIVE')
                ->get()
                ->getRowArray();

            if (! $merchant) {
                throw new AppError('Tenant tidak ditemukan', 404);
            }

            $merchantId = (int) $merchant['id'];
            $now        = now_wib();
            $today      = $now->toDateString();
            (new InventoryService())->ensureDay($merchantId, $today);

            $q        = trim((string) $this->request->getGet('q'));
            $category = trim((string) $this->request->getGet('category'));

            $builder = $db->table('menus m')
                ->select('m.*, c.name AS category_name, c.slug AS category_slug, mid.daily_stock, mid.reserved_qty, mid.sold_qty, mid.waste_qty')
                ->join('menu_categories c', 'c.id = m.category_id')
                ->join('menu_inventory_daily mid', 'mid.menu_id = m.id AND mid.stock_date = ' . $db->escape($today), 'left')
                ->where('m.merchant_id', $merchantId)
                ->where('m.is_active', 1)
                ->where('m.archived_at', null);

            if ($q !== '') {
                $builder->like('m.name', $q);
            }
            if ($category !== '') {
                $builder->where('c.slug', $category);
            }

            $menus = $builder->orderBy('c.sort_order', 'ASC')->orderBy('m.name', 'ASC')->get()->getResultArray();
            foreach ($menus as &$menu) {
                $remaining            = max(0, (int) ($menu['daily_stock'] ?? 0) - (int) ($menu['reserved_qty'] ?? 0) - (int) ($menu['sold_qty'] ?? 0) - (int) ($menu['waste_qty'] ?? 0));
                $menu['remaining_qty'] = $remaining;
                $menu['is_sold_out']   = $remaining <= 0;
            }
            unset($menu);

            $hours = $db->table('merchant_hours')
                ->where('merchant_id', $merchantId)
                ->orderBy('day_of_week', 'ASC')
                ->get()
                ->getResultArray();

            return $this->respond([
                'tenant' => $merchant,
                'hours'  => $hours,
                'menus'  => $menus,
            ]);
        });
    }
}
