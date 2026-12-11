<?php

namespace Tests\Feature;

use App\Services\ExpirationService;
use CodeIgniter\I18n\Time;
use Tests\Support\ApiTestCase;

class ExpirationMidnightTest extends ApiTestCase
{
    public function testAc17ExpirationWithoutCronAndIdempotentRelease(): void
    {
        Time::setTestNow('2026-12-11 10:00:00', 'Asia/Jakarta');
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();

        // Order 1 expired via opening customer order page
        $co1 = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 3]],
        ]);
        $co1->assertStatus(201);
        $o1 = json_decode($co1->getJSON(), true);

        // Order 2 expired via catalog sweep
        $co2 = $this->postJsonAs('customer2@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 2]],
        ]);
        $co2->assertStatus(201);
        $o2 = json_decode($co2->getJSON(), true);

        // Advance time 16 minutes past checkout
        Time::setTestNow('2026-12-11 10:16:00', 'Asia/Jakarta');

        // Trigger 1: open order page for o1
        $show = $this->getAs('customer1@foodorder.test', '/orders/' . $o1['order']['order_code']);
        $show->assertStatus(200);
        $showData = json_decode($show->getJSON(), true);
        $this->assertSame('EXPIRED', $showData['order']['status']);

        // Trigger 2: open catalog (sweeps o2)
        $this->get('/')->assertStatus(200);

        // Trigger 3: call expireOne again (double trigger must not release twice)
        (new ExpirationService())->expireOne((int) $o1['order']['id']);
        (new ExpirationService())->expireOne((int) $o2['order']['id']);

        $inv = $this->db->table('menu_inventory_daily')->where('menu_id', $menu['id'])->where('stock_date', '2026-12-11')->get()->getRowArray();
        $this->assertSame(0, (int) $inv['reserved_qty']);

        $hist1 = $this->db->table('order_status_history')->where('order_id', $o1['order']['id'])->where('to_status', 'EXPIRED')->countAllResults();
        $hist2 = $this->db->table('order_status_history')->where('order_id', $o2['order']['id'])->where('to_status', 'EXPIRED')->countAllResults();
        $this->assertSame(1, $hist1);
        $this->assertSame(1, $hist2);

        $pay2 = $this->db->table('payments')->where('order_id', $o2['order']['id'])->get()->getRowArray();
        $this->assertSame('EXPIRED', $pay2['status']);
    }

    public function testAc18MidnightRolloverUsesOrderInventoryId(): void
    {
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();

        // Order A checkout at 23:55 on Dec 10
        Time::setTestNow('2026-12-10 23:55:00', 'Asia/Jakarta');
        $coA = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 2]],
        ]);
        $coA->assertStatus(201);
        $oA = json_decode($coA->getJSON(), true);

        // Order B checkout at 23:58 on Dec 10
        Time::setTestNow('2026-12-10 23:58:00', 'Asia/Jakarta');
        $coB = $this->postJsonAs('customer2@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 3]],
        ]);
        $coB->assertStatus(201);
        $oB = json_decode($coB->getJSON(), true);

        // Pay Order A at 00:05 on Dec 11 (before 00:10 expired_at)
        Time::setTestNow('2026-12-11 00:05:00', 'Asia/Jakarta');
        $payA = $this->postAs('customer1@foodorder.test', '/pay/' . $oA['payment']['payment_reference'] . '/simulate', ['action' => 'PAY']);
        $payA->assertStatus(200);

        // Expire Order B at 00:14 on Dec 11 (after 00:13 expired_at)
        Time::setTestNow('2026-12-11 00:14:00', 'Asia/Jakarta');
        $this->get('/')->assertStatus(200);

        $rowDec10 = $this->db->table('menu_inventory_daily')->where('menu_id', $menu['id'])->where('stock_date', '2026-12-10')->get()->getRowArray();
        $rowDec11 = $this->db->table('menu_inventory_daily')->where('menu_id', $menu['id'])->where('stock_date', '2026-12-11')->get()->getRowArray();

        $this->assertSame(0, (int) $rowDec10['reserved_qty']);
        $this->assertSame(2, (int) $rowDec10['sold_qty']);

        $this->assertNotNull($rowDec11);
        $this->assertSame(0, (int) $rowDec11['reserved_qty']);
        $this->assertSame(0, (int) $rowDec11['sold_qty']);
        $this->assertSame(20, (int) $rowDec11['daily_stock']);
    }
}
