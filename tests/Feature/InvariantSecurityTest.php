<?php

namespace Tests\Feature;

use App\Services\ExpirationService;
use CodeIgniter\I18n\Time;
use CodeIgniter\Security\Exceptions\SecurityException;
use Tests\Support\ApiTestCase;

class InvariantSecurityTest extends ApiTestCase
{
    public function testAc35GlobalStockAndRefundPairingInvariants(): void
    {
        Time::setTestNow('2026-12-11 09:00:00', 'Asia/Jakarta');
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();
        $mid  = (int) $menu['id'];

        // 1. Order stays PENDING_PAYMENT (2)
        $this->postJsonAs('customer1@foodorder.test', '/checkout', ['payment_method' => 'ONLINE', 'items' => [['menu_id' => $mid, 'quantity' => 2]]])->assertStatus(201);

        // 2. Order CANCELLED (1)
        $c = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', ['payment_method' => 'ONLINE', 'items' => [['menu_id' => $mid, 'quantity' => 1]]])->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/orders/' . $c['order']['order_code'] . '/cancel')->assertStatus(200);

        // 3. Order PAID -> REJECTED (2, returns to stock)
        $r1 = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', ['payment_method' => 'ONLINE', 'items' => [['menu_id' => $mid, 'quantity' => 2]]])->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/pay/' . $r1['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $r1['order']['id'] . '/reject', ['reason' => 'Habis mendadak'])->assertStatus(200);

        // 4. Order PROCESSING -> REJECTED (3, becomes waste) + cash refund processed
        $r2 = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', ['payment_method' => 'CASH', 'items' => [['menu_id' => $mid, 'quantity' => 3]]])->getJSON(), true);
        $this->postAs('staff1@foodorder.test', '/cashier/orders/' . $r2['order']['id'] . '/confirm')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $r2['order']['id'] . '/start')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $r2['order']['id'] . '/reject', ['reason' => 'Tumpah di dapur'])->assertStatus(200);
        $ref2 = $this->db->table('refunds')->where('order_id', $r2['order']['id'])->get()->getRowArray();
        $this->postAs('staff1@foodorder.test', '/merchant/refunds/' . $ref2['id'] . '/process')->assertStatus(200);

        // 5. Order COMPLETED (2)
        $done = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', ['payment_method' => 'ONLINE', 'items' => [['menu_id' => $mid, 'quantity' => 2]]])->getJSON(), true);
        $paidDone = json_decode($this->postAs('customer1@foodorder.test', '/pay/' . $done['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->getJSON(), true);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $done['order']['id'] . '/start')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $done['order']['id'] . '/ready')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/pickup/redeem', ['code' => $paidDone['pickup_code']['code']])->assertStatus(200);

        // Assert AC-35 invariants for every row in menu_inventory_daily
        $invs = $this->db->table('menu_inventory_daily')->get()->getResultArray();
        foreach ($invs as $inv) {
            $invId = (int) $inv['id'];
            $expectedReserved = (int) $this->db->query(
                "SELECT COALESCE(SUM(oi.quantity), 0) AS q FROM order_items oi JOIN orders o ON o.id = oi.order_id "
                . "WHERE oi.inventory_id = ? AND o.status IN ('PENDING_PAYMENT', 'PENDING_CASH_CONFIRMATION')",
                [$invId]
            )->getRowArray()['q'];

            $expectedSold = (int) $this->db->query(
                "SELECT COALESCE(SUM(oi.quantity), 0) AS q FROM order_items oi JOIN orders o ON o.id = oi.order_id "
                . "WHERE oi.inventory_id = ? AND o.status IN ('PAID', 'PROCESSING', 'READY', 'COMPLETED', 'NOT_COLLECTED')",
                [$invId]
            )->getRowArray()['q'];

            $expectedWaste = (int) $this->db->query(
                "SELECT COALESCE(SUM(oi.quantity), 0) AS q FROM order_items oi "
                . "JOIN orders o ON o.id = oi.order_id "
                . "JOIN order_status_history h ON h.order_id = o.id AND h.to_status = 'REJECTED' AND h.from_status = 'PROCESSING' "
                . "WHERE oi.inventory_id = ? AND o.status = 'REJECTED'",
                [$invId]
            )->getRowArray()['q'];

            $this->assertSame($expectedReserved, (int) $inv['reserved_qty']);
            $this->assertSame($expectedSold, (int) $inv['sold_qty']);
            $this->assertSame($expectedWaste, (int) $inv['waste_qty']);
            $this->assertLessThanOrEqual((int) $inv['daily_stock'], (int) $inv['reserved_qty'] + (int) $inv['sold_qty'] + (int) $inv['waste_qty']);
        }

        // Assert every refund pairs with its payment status
        $refunds = $this->db->table('refunds r')
            ->select('r.status AS refund_status, p.status AS payment_status')
            ->join('payments p', 'p.id = r.payment_id')
            ->get()
            ->getResultArray();

        $expectedMap = ['PENDING' => 'REFUND_PENDING', 'REFUNDED' => 'REFUNDED', 'FAILED' => 'REFUND_FAILED'];
        foreach ($refunds as $row) {
            $this->assertSame($expectedMap[$row['refund_status']], $row['payment_status']);
        }
    }

    public function testAc40SecurityXssCsrfAndSqlInjection(): void
    {
        $cat = $this->db->table('menu_categories')->where('slug', 'makanan')->get()->getRowArray();

        // 1. XSS payload in menu name stored as text, returned as JSON (not HTML), and esc() escapes it
        $xssName = '<script>alert(1)</script> Nasi';
        $res     = $this->postAs('merchant1@foodorder.test', '/merchant/menus', [
            'category_id' => $cat['id'],
            'name'        => $xssName,
            'price'       => '15000',
        ]);
        $res->assertStatus(201);
        $this->assertStringContainsString('application/json', $res->response()->getHeaderLine('Content-Type'));
        $this->assertStringNotContainsString('<script>', esc($xssName));

        // 2. POST without CSRF -> 403
        try {
            $noCsrf = $this->withSession($this->sessionFor('merchant1@foodorder.test'))
                ->post('/merchant/menus', ['category_id' => $cat['id'], 'name' => 'NoCSRF', 'price' => '10000']);
            $noCsrf->assertStatus(403);
        } catch (SecurityException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // 3. SQL injection in catalog search -> 200 with 0 matching menus, no SQL error
        $sqli = $this->get('/?q=' . urlencode("' OR 1=1 --"));
        $sqli->assertStatus(200);
        $sData = json_decode($sqli->getJSON(), true);
        $this->assertCount(0, $sData['menus']);
    }
}
