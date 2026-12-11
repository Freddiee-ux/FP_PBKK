<?php

namespace Tests\Feature;

use App\Services\InventoryService;
use CodeIgniter\I18n\Time;
use Tests\Support\ApiTestCase;

class CatalogCartCheckoutTest extends ApiTestCase
{
    private function warungMenus(): array
    {
        $m1 = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        return $this->db->table('menus')
            ->where('merchant_id', $m1['id'])
            ->orderBy('price', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function testAc06ArchivedTenantHiddenFromCatalogAndCheckoutRejected(): void
    {
        $m1    = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menus = $this->warungMenus();

        $this->postAs('admin@foodorder.test', '/admin/merchants/' . $m1['id'] . '/archive')->assertStatus(200);

        $cat  = $this->get('/');
        $cat->assertStatus(200);
        $data = json_decode($cat->getJSON(), true);
        $slugs = array_column($data['tenants'], 'slug');
        $this->assertNotContains('warung-nusantara', $slugs);

        $this->get('/tenants/warung-nusantara')->assertStatus(404);

        $co = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 1]],
        ]);
        $co->assertStatus(422);
    }

    public function testAc07CheckoutRejectedWhenClosedOrOutsideHours(): void
    {
        $m1    = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menus = $this->warungMenus();
        $today = now_wib()->toDateString();
        (new InventoryService())->ensureDay((int) $m1['id'], $today);

        // Temporarily closed
        $this->postAs('merchant1@foodorder.test', '/merchant/open', ['is_open' => false])->assertStatus(200);
        $co1 = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 1]],
        ]);
        $co1->assertStatus(422);
        $co1->assertJSONFragment(['message' => 'Tenant sedang tutup']);

        // Reopen, then set operating hours outside current time
        $this->postAs('merchant1@foodorder.test', '/merchant/open', ['is_open' => true])->assertStatus(200);
        Time::setTestNow('2026-12-11 22:30:00', 'Asia/Jakarta');
        $this->db->table('merchant_hours')
            ->where('merchant_id', $m1['id'])
            ->update(['open_time' => '08:00:00', 'close_time' => '21:00:00']);

        $co2 = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 1]],
        ]);
        $co2->assertStatus(422);
        $co2->assertJSONFragment(['message' => 'Tenant sedang tutup']);

        $this->assertSame(0, $this->db->table('orders')->countAllResults());
        $inv = $this->db->table('menu_inventory_daily')
            ->where('menu_id', $menus[0]['id'])
            ->where('stock_date', '2026-12-11')
            ->get()
            ->getRowArray();
        $this->assertSame(0, (int) ($inv['reserved_qty'] ?? 0));
    }

    public function testAc11CatalogShowsActiveMenusRemainingAndSearch(): void
    {
        $res = $this->get('/tenants/warung-nusantara');
        $res->assertStatus(200);
        $data = json_decode($res->getJSON(), true);
        $this->assertCount(2, $data['menus']);
        $this->assertSame(20, $data['menus'][0]['remaining_qty']);

        $search = $this->get('/?q=Bakso');
        $search->assertStatus(200);
        $sData = json_decode($search->getJSON(), true);
        $this->assertCount(1, $sData['menus']);
        $this->assertStringContainsString('Bakso', $sData['menus'][0]['name']);
    }

    public function testAc12CartValidatesSingleTenantQtyAndNoteLength(): void
    {
        $menus1 = $this->warungMenus();
        $m2     = $this->db->table('merchants')->where('slug', 'kedai-bakso-maju')->get()->getRowArray();
        $menu2  = $this->db->table('menus')->where('merchant_id', $m2['id'])->get()->getRowArray();

        // Add valid item to session cart
        $this->postAs('customer1@foodorder.test', '/cart', [
            'menu_id'  => $menus1[0]['id'],
            'quantity' => 2,
            'note'     => 'Pedas',
        ])->assertStatus(200);

        $savedCart = session()->get('cart');

        // Different tenant rejected
        \Config\Services::resetSingle('security');
        $diff = $this->withSession(array_merge($this->sessionFor('customer1@foodorder.test'), ['cart' => $savedCart]))
            ->withHeaders(['X-CSRF-TOKEN' => $this->csrfToken])
            ->post('/cart', [
                'csrf_test_name' => $this->csrfToken,
                'menu_id'        => $menu2['id'],
                'quantity'       => 1,
            ]);
        $diff->assertStatus(422);

        // Qty 0 and 11 rejected
        $this->postAs('customer1@foodorder.test', '/cart', ['menu_id' => $menus1[0]['id'], 'quantity' => 0])->assertStatus(422);
        $this->postAs('customer1@foodorder.test', '/cart', ['menu_id' => $menus1[0]['id'], 'quantity' => 11])->assertStatus(422);

        // Note 101 chars rejected
        $this->postAs('customer1@foodorder.test', '/cart', [
            'menu_id'  => $menus1[0]['id'],
            'quantity' => 1,
            'note'     => str_repeat('a', 101),
        ])->assertStatus(422);
    }

    public function testAc13CheckoutRecalculatesFromDbAndPreservesSnapshot(): void
    {
        $menus = $this->warungMenus(); // [0] 15000, [1] 12000

        $res = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'subtotal'       => 1,
            'total_amount'   => 1,
            'items'          => [
                ['menu_id' => (int) $menus[0]['id'], 'quantity' => 2, 'price' => 1],
                ['menu_id' => (int) $menus[1]['id'], 'quantity' => 1, 'price' => 1],
            ],
        ]);
        $res->assertStatus(201);
        $data = json_decode($res->getJSON(), true);

        $this->assertSame('42000.00', $data['order']['subtotal']);
        $this->assertSame('2000.00', $data['order']['service_fee']);
        $this->assertSame('44000.00', $data['order']['total_amount']);
        $this->assertSame('PENDING_PAYMENT', $data['order']['status']);
        $this->assertSame('PENDING', $data['payment']['status']);
        $this->assertSame(1, (int) $data['payment']['attempt_no']);
        $this->assertNotEmpty($data['items'][0]['inventory_id']);

        $today = now_wib()->toDateString();
        $inv0  = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[0]['id'])->where('stock_date', $today)->get()->getRowArray();
        $inv1  = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[1]['id'])->where('stock_date', $today)->get()->getRowArray();
        $this->assertSame(2, (int) $inv0['reserved_qty']);
        $this->assertSame(1, (int) $inv1['reserved_qty']);

        // AC-09 snapshot check: changing price and archiving menu leaves old order_items unchanged
        $this->putAs('merchant1@foodorder.test', '/merchant/menus/' . $menus[0]['id'], ['price' => 99000])->assertStatus(200);
        $this->postAs('merchant1@foodorder.test', '/merchant/menus/' . $menus[0]['id'] . '/archive')->assertStatus(200);

        $oldItem = $this->db->table('order_items')->where('order_id', $data['order']['id'])->where('menu_id', $menus[0]['id'])->get()->getRowArray();
        $this->assertSame('15000.00', $oldItem['unit_price']);
        $this->assertSame($menus[0]['name'], $oldItem['menu_name']);
    }

    public function testAc14OnlyOneCheckoutWinsLastPortion(): void
    {
        $menus = $this->warungMenus();
        $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $menus[0]['id'], ['daily_stock' => 1])->assertStatus(200);

        $wins = 0;
        $fails = 0;
        for ($i = 0; $i < 5; $i++) {
            $res = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
                'payment_method' => 'ONLINE',
                'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 1]],
            ]);
            if ($res->response()->getStatusCode() === 201) {
                $wins++;
            } else {
                $res->assertStatus(422);
                $res->assertJSONFragment(['message' => 'Stok tidak cukup']);
                $fails++;
            }
        }

        $this->assertSame(1, $wins);
        $this->assertSame(4, $fails);
        $inv = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[0]['id'])->where('stock_date', now_wib()->toDateString())->get()->getRowArray();
        $this->assertSame(1, (int) $inv['reserved_qty']);
    }

    public function testAc15PartialShortageRollsBackEntireOrder(): void
    {
        $menus = $this->warungMenus();
        $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $menus[0]['id'], ['daily_stock' => 3])->assertStatus(200);
        $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $menus[1]['id'], ['daily_stock' => 1])->assertStatus(200);

        // Order A+B where A is sufficient (2 <= 3) and B is short (2 > 1) -> entire checkout rolls back
        $fail = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [
                ['menu_id' => (int) $menus[0]['id'], 'quantity' => 2],
                ['menu_id' => (int) $menus[1]['id'], 'quantity' => 2],
            ],
        ]);
        $fail->assertStatus(422);
        $inv0 = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[0]['id'])->where('stock_date', now_wib()->toDateString())->get()->getRowArray();
        $this->assertSame(0, (int) $inv0['reserved_qty']);

        // Two checkouts of 2 portions each against stock 3 -> 1 wins, 1 fails
        $r1 = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 2]],
        ]);
        $r1->assertStatus(201);

        $r2 = $this->postJsonAs('customer2@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 2]],
        ]);
        $r2->assertStatus(422);

        $inv0After = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[0]['id'])->where('stock_date', now_wib()->toDateString())->get()->getRowArray();
        $this->assertSame(2, (int) $inv0After['reserved_qty']);
    }

    public function testAc16CustomerCancelPendingPaidAndOtherCustomer(): void
    {
        $menus = $this->warungMenus();
        $co    = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 2]],
        ]);
        $co->assertStatus(201);
        $order = json_decode($co->getJSON(), true);

        // Other customer cancelling -> 404
        $this->postAs('customer2@foodorder.test', '/orders/' . $order['order']['order_code'] . '/cancel')->assertStatus(404);

        // Owner cancels PENDING_PAYMENT -> CANCELLED, payment CANCELLED, stock released
        $cancel = $this->postAs('customer1@foodorder.test', '/orders/' . $order['order']['order_code'] . '/cancel');
        $cancel->assertStatus(200);
        $cancel->assertJSONFragment(['status' => 'CANCELLED']);

        $pay = $this->db->table('payments')->where('order_id', $order['order']['id'])->get()->getRowArray();
        $this->assertSame('CANCELLED', $pay['status']);
        $inv = $this->db->table('menu_inventory_daily')->where('menu_id', $menus[0]['id'])->where('stock_date', now_wib()->toDateString())->get()->getRowArray();
        $this->assertSame(0, (int) $inv['reserved_qty']);

        // Paid order cannot be cancelled -> 409
        $co2 = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menus[0]['id'], 'quantity' => 1]],
        ]);
        $o2 = json_decode($co2->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/pay/' . $o2['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->assertStatus(200);
        $this->postAs('customer1@foodorder.test', '/orders/' . $o2['order']['order_code'] . '/cancel')->assertStatus(409);
    }
}
