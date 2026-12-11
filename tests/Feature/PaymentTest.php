<?php

namespace Tests\Feature;

use App\Services\PaymentService;
use CodeIgniter\I18n\Time;
use Tests\Support\ApiTestCase;

class PaymentTest extends ApiTestCase
{
    private function checkoutOne(string $method = 'ONLINE'): array
    {
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();
        $res  = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => $method,
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 2]],
        ]);
        $res->assertStatus(201);
        return json_decode($res->getJSON(), true);
    }

    public function testAc19SimulatorPayMovesToPaidNotCompletedAndIssuesPickupCode(): void
    {
        $co  = $this->checkoutOne('ONLINE');
        $res = $this->postAs('customer1@foodorder.test', '/pay/' . $co['payment']['payment_reference'] . '/simulate', ['action' => 'PAY']);
        $res->assertStatus(200);
        $data = json_decode($res->getJSON(), true);

        $this->assertSame('PAID', $data['order']['status']);
        $this->assertSame('PAID', $data['payment']['status']);
        $this->assertSame('VALID', $data['pickup_code']['status']);
        $this->assertSame(6, strlen($data['pickup_code']['code']));
        $this->assertSame(64, strlen($data['pickup_code']['qr_token']));

        $inv = $this->db->table('menu_inventory_daily')->where('id', $co['items'][0]['inventory_id'])->get()->getRowArray();
        $this->assertSame(0, (int) $inv['reserved_qty']);
        $this->assertSame(2, (int) $inv['sold_qty']);
    }

    public function testAc20WebhookVerificationIdempotencyAndForbiddenTransition(): void
    {
        $co  = $this->checkoutOne('ONLINE');
        $svc = new PaymentService();
        $ref = $co['payment']['payment_reference'];
        $amt = (float) $co['payment']['amount'];

        // 1. Bad HMAC -> 401
        $raw1 = json_encode(['payment_reference' => $ref, 'event_id' => 'evt_1', 'status' => 'PAID', 'amount' => $amt, 'currency' => 'IDR', 'paid_at' => now_wib()->toDateTimeString()]);
        $this->postWebhook($raw1, 'bad_sig')->assertStatus(401);

        // 2. Wrong amount -> 422
        $raw2 = json_encode(['payment_reference' => $ref, 'event_id' => 'evt_2', 'status' => 'PAID', 'amount' => 1, 'currency' => 'IDR', 'paid_at' => now_wib()->toDateTimeString()]);
        $this->postWebhook($raw2, $svc->signPayload($raw2))->assertStatus(422);

        // 3. Unknown reference -> 404
        $raw3 = json_encode(['payment_reference' => 'PAY-UNKNOWN', 'event_id' => 'evt_3', 'status' => 'PAID', 'amount' => $amt, 'currency' => 'IDR', 'paid_at' => now_wib()->toDateTimeString()]);
        $this->postWebhook($raw3, $svc->signPayload($raw3))->assertStatus(404);

        // 4. Valid callback twice -> 200 then 200 duplicate
        $rawOk = json_encode(['payment_reference' => $ref, 'event_id' => 'evt_ok_1', 'status' => 'PAID', 'amount' => $amt, 'currency' => 'IDR', 'paid_at' => now_wib()->toDateTimeString()]);
        $sigOk = $svc->signPayload($rawOk);
        $this->postWebhook($rawOk, $sigOk)->assertStatus(200);

        $dup = $this->postWebhook($rawOk, $sigOk);
        $dup->assertStatus(200);
        $dup->assertJSONFragment(['message' => 'duplicate']);

        $inv = $this->db->table('menu_inventory_daily')->where('id', $co['items'][0]['inventory_id'])->get()->getRowArray();
        $this->assertSame(2, (int) $inv['sold_qty']);
        $this->assertSame(1, $this->db->table('pickup_codes')->where('order_id', $co['order']['id'])->countAllResults());

        // 5. FAILED callback on already PAID payment -> 409, payment stays PAID
        $rawFail = json_encode(['payment_reference' => $ref, 'event_id' => 'evt_fail_after_paid', 'status' => 'FAILED', 'amount' => $amt, 'currency' => 'IDR']);
        $this->postWebhook($rawFail, $svc->signPayload($rawFail))->assertStatus(409);

        $pay = $this->db->table('payments')->where('id', $co['payment']['id'])->get()->getRowArray();
        $this->assertSame('PAID', $pay['status']);
        $this->assertSame(6, $this->db->table('payment_logs')->countAllResults());
    }

    public function testAc21LatePaymentOnExpiredCancelledAndFailedCreatesRefund(): void
    {
        $svc = new PaymentService();

        // A) EXPIRED order
        Time::setTestNow('2026-12-11 10:00:00', 'Asia/Jakarta');
        $coExp = $this->checkoutOne('ONLINE');
        Time::setTestNow('2026-12-11 10:20:00', 'Asia/Jakarta');
        $this->getAs('customer1@foodorder.test', '/orders/' . $coExp['order']['order_code'])->assertStatus(200);

        $rawA = json_encode(['payment_reference' => $coExp['payment']['payment_reference'], 'event_id' => 'late_a', 'status' => 'PAID', 'amount' => (float) $coExp['payment']['amount'], 'currency' => 'IDR', 'paid_at' => '2026-12-11 10:20:00']);
        $this->postWebhook($rawA, $svc->signPayload($rawA))->assertStatus(200);

        // B) CANCELLED order
        $coCan = $this->checkoutOne('ONLINE');
        $this->postAs('customer1@foodorder.test', '/orders/' . $coCan['order']['order_code'] . '/cancel')->assertStatus(200);
        $rawB = json_encode(['payment_reference' => $coCan['payment']['payment_reference'], 'event_id' => 'late_b', 'status' => 'PAID', 'amount' => (float) $coCan['payment']['amount'], 'currency' => 'IDR', 'paid_at' => '2026-12-11 10:20:00']);
        $this->postWebhook($rawB, $svc->signPayload($rawB))->assertStatus(200);

        // C) FAILED attempt
        $coFail = $this->checkoutOne('ONLINE');
        $this->postAs('customer1@foodorder.test', '/pay/' . $coFail['payment']['payment_reference'] . '/simulate', ['action' => 'FAIL'])->assertStatus(200);
        $rawC = json_encode(['payment_reference' => $coFail['payment']['payment_reference'], 'event_id' => 'late_c', 'status' => 'PAID', 'amount' => (float) $coFail['payment']['amount'], 'currency' => 'IDR', 'paid_at' => '2026-12-11 10:20:00']);
        $this->postWebhook($rawC, $svc->signPayload($rawC))->assertStatus(200);

        foreach ([$coExp, $coCan, $coFail] as $co) {
            $pay = $this->db->table('payments')->where('id', $co['payment']['id'])->get()->getRowArray();
            $this->assertSame('REFUND_PENDING', $pay['status']);
            $ref = $this->db->table('refunds')->where('payment_id', $co['payment']['id'])->get()->getRowArray();
            $this->assertSame('LATE_PAYMENT', $ref['reason_type']);
            $this->assertSame('PENDING', $ref['status']);
        }

        // Order statuses untouched: EXPIRED, CANCELLED, PENDING_PAYMENT
        $this->assertSame('EXPIRED', $this->db->table('orders')->where('id', $coExp['order']['id'])->get()->getRowArray()['status']);
        $this->assertSame('CANCELLED', $this->db->table('orders')->where('id', $coCan['order']['id'])->get()->getRowArray()['status']);
        $this->assertSame('PENDING_PAYMENT', $this->db->table('orders')->where('id', $coFail['order']['id'])->get()->getRowArray()['status']);
    }

    public function testAc22RetryPaymentAfterFailAndBlockWhilePending(): void
    {
        $co = $this->checkoutOne('ONLINE');

        // Creating new attempt while attempt 1 is PENDING -> 409
        $this->postAs('customer1@foodorder.test', '/orders/' . $co['order']['order_code'] . '/payments')->assertStatus(409);

        // Fail attempt 1 -> order remains PENDING_PAYMENT
        $this->postAs('customer1@foodorder.test', '/pay/' . $co['payment']['payment_reference'] . '/simulate', ['action' => 'FAIL'])->assertStatus(200);
        $this->assertSame('PENDING_PAYMENT', $this->db->table('orders')->where('id', $co['order']['id'])->get()->getRowArray()['status']);

        // Create attempt 2 -> 201, then PAY -> PAID
        $att2Res = $this->postAs('customer1@foodorder.test', '/orders/' . $co['order']['order_code'] . '/payments');
        $att2Res->assertStatus(201);
        $att2 = json_decode($att2Res->getJSON(), true);
        $this->assertSame(2, (int) $att2['attempt_no']);

        $pay2 = $this->postAs('customer1@foodorder.test', '/pay/' . $att2['payment_reference'] . '/simulate', ['action' => 'PAY']);
        $pay2->assertStatus(200);
        $this->assertSame('PAID', $this->db->table('orders')->where('id', $co['order']['id'])->get()->getRowArray()['status']);
    }

    public function testAc23CashConfirmationTenantIsolationAndExpiry(): void
    {
        Time::setTestNow('2026-12-11 11:00:00', 'Asia/Jakarta');
        $co = $this->checkoutOne('CASH');
        $this->assertSame('PENDING_CASH_CONFIRMATION', $co['order']['status']);

        // Other tenant staff -> 404
        $this->postAs('staff2@foodorder.test', '/cashier/orders/' . $co['order']['id'] . '/confirm')->assertStatus(404);

        // Own tenant staff confirms -> PAID with confirmed_by
        $staff1 = $this->userByEmail('staff1@foodorder.test');
        $ok     = $this->postAs('staff1@foodorder.test', '/cashier/orders/' . $co['order']['id'] . '/confirm');
        $ok->assertStatus(200);
        $okData = json_decode($ok->getJSON(), true);
        $this->assertSame('PAID', $okData['order']['status']);
        $this->assertSame((int) $staff1['id'], (int) $okData['payment']['confirmed_by']);

        // Cash order expired before confirmation -> 409 & order EXPIRED
        $co2 = $this->checkoutOne('CASH');
        Time::setTestNow('2026-12-11 11:20:00', 'Asia/Jakarta');
        $late = $this->postAs('staff1@foodorder.test', '/cashier/orders/' . $co2['order']['id'] . '/confirm');
        $late->assertStatus(409);
        $this->assertSame('EXPIRED', $this->db->table('orders')->where('id', $co2['order']['id'])->get()->getRowArray()['status']);
    }
}
