<?php

namespace Tests\Feature;

use App\Services\ExpirationService;
use CodeIgniter\I18n\Time;
use Tests\Support\ApiTestCase;

class KitchenPickupRefundTest extends ApiTestCase
{
    private function createPaidOrder(string $method = 'ONLINE', int $qty = 2): array
    {
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();
        $co   = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => $method,
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => $qty]],
        ]);
        $co->assertStatus(201);
        $data = json_decode($co->getJSON(), true);

        if ($method === 'ONLINE') {
            $pay = $this->postAs('customer1@foodorder.test', '/pay/' . $data['payment']['payment_reference'] . '/simulate', ['action' => 'PAY']);
            $pay->assertStatus(200);
            return json_decode($pay->getJSON(), true);
        }

        $conf = $this->postAs('staff1@foodorder.test', '/cashier/orders/' . $data['order']['id'] . '/confirm');
        $conf->assertStatus(200);
        return json_decode($conf->getJSON(), true);
    }

    public function testAc24Ac25Ac26KitchenTransitionsIllegalAndDoubleStart(): void
    {
        $paid    = $this->createPaidOrder('ONLINE');
        $orderId = (int) $paid['order']['id'];

        // Cross-tenant kitchen access -> 404 (AC-05)
        $this->postAs('staff2@foodorder.test', '/kitchen/orders/' . $orderId . '/start')->assertStatus(404);

        // AC-24: board shows PAID order
        $board = $this->getAs('staff1@foodorder.test', '/kitchen/board');
        $board->assertStatus(200);
        $bData = json_decode($board->getJSON(), true);
        $this->assertCount(1, $bData['PAID']);

        // AC-25: PAID -> READY rejected (409)
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/ready')->assertStatus(409);

        // AC-24 + AC-26: Start cooking once succeeds, second start returns 409 "Status pesanan sudah berubah"
        $s1 = $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/start');
        $s1->assertStatus(200);
        $s1->assertJSONFragment(['status' => 'PROCESSING']);

        $s2 = $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/start');
        $s2->assertStatus(409);
        $s2->assertJSONFragment(['message' => 'Status pesanan sudah berubah']);

        $this->assertSame(1, $this->db->table('order_status_history')->where('order_id', $orderId)->where('to_status', 'PROCESSING')->countAllResults());

        // Mark READY -> ready_at filled
        $rdy = $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/ready');
        $rdy->assertStatus(200);
        $rdyData = json_decode($rdy->getJSON(), true);
        $this->assertSame('READY', $rdyData['status']);
        $this->assertNotNull($rdyData['ready_at']);

        // AC-25: READY -> PROCESSING rejected (409)
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/start')->assertStatus(409);

        // AC-25: PENDING_PAYMENT -> PROCESSING rejected (409)
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();
        $pend = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 1]],
        ])->getJSON(), true);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $pend['order']['id'] . '/start')->assertStatus(409);
    }

    public function testAc27Ac28RejectPaidAndProcessingAndBlockReady(): void
    {
        // AC-27: Reject PAID -> stock returns, refund ORDER_REJECTED, pickup VOID
        $paid1 = $this->createPaidOrder('ONLINE', 2);
        $id1   = (int) $paid1['order']['id'];
        $invId = (int) $this->db->table('order_items')->where('order_id', $id1)->get()->getRowArray()['inventory_id'];

        // Short reason (3 chars) rejected
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id1 . '/reject', ['reason' => 'abc'])->assertStatus(422);

        $rej1 = $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id1 . '/reject', ['reason' => 'Bahan habis mendadak']);
        $rej1->assertStatus(200);
        $rej1->assertJSONFragment(['status' => 'REJECTED']);

        $invAfter1 = $this->db->table('menu_inventory_daily')->where('id', $invId)->get()->getRowArray();
        $this->assertSame(0, (int) $invAfter1['sold_qty']);
        $this->assertSame(0, (int) $invAfter1['waste_qty']);
        $this->assertSame('VOID', $this->db->table('pickup_codes')->where('order_id', $id1)->get()->getRowArray()['status']);
        $this->assertSame('REFUND_PENDING', $this->db->table('payments')->where('order_id', $id1)->get()->getRowArray()['status']);
        $this->assertSame('ORDER_REJECTED', $this->db->table('refunds')->where('order_id', $id1)->get()->getRowArray()['reason_type']);

        // AC-28: Reject PROCESSING -> sold down, waste up; Reject READY -> 409
        $paid2 = $this->createPaidOrder('CASH', 3);
        $id2   = (int) $paid2['order']['id'];
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id2 . '/start')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id2 . '/reject', ['reason' => 'Gosong saat dimasak'])->assertStatus(200);

        $invAfter2 = $this->db->table('menu_inventory_daily')->where('id', $invId)->get()->getRowArray();
        $this->assertSame(0, (int) $invAfter2['sold_qty']);
        $this->assertSame(3, (int) $invAfter2['waste_qty']);

        $paid3 = $this->createPaidOrder('ONLINE', 1);
        $id3   = (int) $paid3['order']['id'];
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id3 . '/start')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id3 . '/ready')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id3 . '/reject', ['reason' => 'Sudah jadi tapi ditolak'])->assertStatus(409);
    }

    public function testAc29RefundProcessingAuthorizationFailAndRetry(): void
    {
        // Online refund
        $online = $this->createPaidOrder('ONLINE', 1);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $online['order']['id'] . '/reject', ['reason' => 'Stok kosong'])->assertStatus(200);
        $onlineRef = $this->db->table('refunds')->where('order_id', $online['order']['id'])->get()->getRowArray();

        // Merchant trying to process online refund -> 403
        $this->postAs('merchant1@foodorder.test', '/merchant/refunds/' . $onlineRef['id'] . '/process')->assertStatus(403);
        // Other tenant trying to access refund -> 404 (AC-05)
        $this->postAs('merchant2@foodorder.test', '/merchant/refunds/' . $onlineRef['id'] . '/process')->assertStatus(404);

        // Super Admin marks failed -> REFUND_FAILED, then retries -> REFUND_PENDING attempt_count 2, then processes -> REFUNDED
        $fail = $this->postAs('admin@foodorder.test', '/admin/refunds/' . $onlineRef['id'] . '/fail', ['reason' => 'Gangguan jaringan']);
        $fail->assertStatus(200);
        $this->assertSame('REFUND_FAILED', $this->db->table('payments')->where('id', $onlineRef['payment_id'])->get()->getRowArray()['status']);

        $retry = $this->postAs('admin@foodorder.test', '/admin/refunds/' . $onlineRef['id'] . '/retry');
        $retry->assertStatus(200);
        $retryData = json_decode($retry->getJSON(), true);
        $this->assertSame(2, (int) $retryData['attempt_count']);
        $this->assertSame('REFUND_PENDING', $this->db->table('payments')->where('id', $onlineRef['payment_id'])->get()->getRowArray()['status']);

        $proc = $this->postAs('admin@foodorder.test', '/admin/refunds/' . $onlineRef['id'] . '/process');
        $proc->assertStatus(200);
        $procData = json_decode($proc->getJSON(), true);
        $this->assertSame('REFUNDED', $procData['status']);
        $this->assertStringStartsWith('RF-', $procData['refund_reference']);
        $this->assertNotNull($procData['processed_by']);

        // Cash refund processed by staff, re-process returns 409
        $cash = $this->createPaidOrder('CASH', 1);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $cash['order']['id'] . '/reject', ['reason' => 'Menu habis'])->assertStatus(200);
        $cashRef = $this->db->table('refunds')->where('order_id', $cash['order']['id'])->get()->getRowArray();

        $this->postAs('admin@foodorder.test', '/admin/refunds/' . $cashRef['id'] . '/process')->assertStatus(403);
        $this->postAs('staff1@foodorder.test', '/merchant/refunds/' . $cashRef['id'] . '/process')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/merchant/refunds/' . $cashRef['id'] . '/process')->assertStatus(409);
    }

    public function testAc30Ac31Ac32Ac34PickupRedeemNotCollectedAndCustomerTracking(): void
    {
        Time::setTestNow('2026-12-11 12:00:00', 'Asia/Jakarta');
        $paid    = $this->createPaidOrder('ONLINE', 1);
        $orderId = (int) $paid['order']['id'];
        $code    = $paid['pickup_code']['code'];

        // Move to PROCESSING: redeem must say "Pesanan belum siap"
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/start')->assertStatus(200);
        $notReady = $this->postAs('staff1@foodorder.test', '/pickup/redeem', ['code' => $code]);
        $notReady->assertStatus(409);
        $notReady->assertJSONFragment(['message' => 'Pesanan belum siap']);

        // Move to READY
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/ready')->assertStatus(200);

        // AC-34: Customer tracking timeline, QR SVG, filter READY, other customer 404
        $this->getAs('customer2@foodorder.test', '/orders/' . $paid['order']['order_code'])->assertStatus(404);
        $track = $this->getAs('customer1@foodorder.test', '/orders/' . $paid['order']['order_code']);
        $track->assertStatus(200);
        $tData = json_decode($track->getJSON(), true);
        $this->assertCount(4, $tData['timeline']); // PENDING_PAYMENT, PAID, PROCESSING, READY

        $qr = $this->getAs('customer1@foodorder.test', '/orders/' . $paid['order']['order_code'] . '/qr.svg');
        $qr->assertStatus(200);
        $this->assertStringContainsString('<svg', $qr->response()->getBody());

        $listReady = $this->getAs('customer1@foodorder.test', '/orders?status=READY');
        $listReady->assertStatus(200);
        $this->assertCount(1, json_decode($listReady->getJSON(), true));

        // AC-30: Other tenant staff gets 404 "Kode tidak ditemukan"
        $wrongTenant = $this->postAs('staff2@foodorder.test', '/pickup/redeem', ['code' => $code]);
        $wrongTenant->assertStatus(404);
        $wrongTenant->assertJSONFragment(['message' => 'Kode tidak ditemukan']);

        // AC-30 + AC-31: Valid redeem succeeds, second redeem fails "Kode sudah dipakai"
        $redeem1 = $this->postAs('staff1@foodorder.test', '/pickup/redeem', ['code' => $code]);
        $redeem1->assertStatus(200);
        $redeem1->assertJSONFragment(['status' => 'COMPLETED']);

        $redeem2 = $this->postAs('staff1@foodorder.test', '/pickup/redeem', ['code' => $code]);
        $redeem2->assertStatus(409);
        $redeem2->assertJSONFragment(['message' => 'Kode sudah dipakai']);

        // AC-25: COMPLETED -> PROCESSING rejected (409)
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $orderId . '/start')->assertStatus(409);

        // AC-32: READY > 60 minutes -> NOT_COLLECTED, code VOID, payment stays PAID, no refund
        $paid2 = $this->createPaidOrder('ONLINE', 1);
        $id2   = (int) $paid2['order']['id'];
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id2 . '/start')->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $id2 . '/ready')->assertStatus(200);

        Time::setTestNow('2026-12-11 13:02:00', 'Asia/Jakarta');
        (new ExpirationService())->expireOne($id2);

        $o2Fresh = $this->db->table('orders')->where('id', $id2)->get()->getRowArray();
        $this->assertSame('NOT_COLLECTED', $o2Fresh['status']);
        $this->assertSame('VOID', $this->db->table('pickup_codes')->where('order_id', $id2)->get()->getRowArray()['status']);
        $this->assertSame('PAID', $this->db->table('payments')->where('order_id', $id2)->get()->getRowArray()['status']);
        $this->assertSame(0, $this->db->table('refunds')->where('order_id', $id2)->countAllResults());
        $this->postAs('staff1@foodorder.test', '/pickup/redeem', ['code' => $paid2['pickup_code']['code']])->assertStatus(409);
    }
}
