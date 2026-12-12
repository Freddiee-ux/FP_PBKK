<?php

namespace Tests\Feature;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\TestResponse;
use Tests\Support\ApiTestCase;

class XenditPaymentTest extends ApiTestCase
{
    private const TEST_WEBHOOK_TOKEN = 'xendit_test_webhook_token_123';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('xendit.webhookToken=' . self::TEST_WEBHOOK_TOKEN);
        $_ENV['xendit.webhookToken']    = self::TEST_WEBHOOK_TOKEN;
        $_SERVER['xendit.webhookToken'] = self::TEST_WEBHOOK_TOKEN;
    }

    protected function tearDown(): void
    {
        putenv('xendit.webhookToken');
        unset($_ENV['xendit.webhookToken'], $_SERVER['xendit.webhookToken']);
        parent::tearDown();
    }

    private function postXenditWebhook(string $rawBody, ?string $token): TestResponse
    {
        \Config\Services::resetSingle('security');
        $headers = ['Content-Type' => 'application/json'];
        if ($token !== null) {
            $headers['X-Callback-Token'] = $token;
        }

        return $this->withHeaders($headers)
            ->withBody($rawBody)
            ->post('/webhooks/xendit');
    }

    private function checkoutXenditStub(): array
    {
        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();

        $res = $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 2]],
        ]);
        $res->assertStatus(201);
        $co = json_decode($res->getJSON(), true);

        // Simulate a payment row created by Xendit driver
        $this->db->table('payments')->where('id', (int) $co['payment']['id'])->update([
            'method'            => 'XENDIT',
            'gateway_reference' => 'inv_test_' . $co['payment']['id'],
            'payment_url'       => 'https://checkout-staging.xendit.co/web/inv_test_' . $co['payment']['id'],
        ]);
        $co['payment'] = $this->db->table('payments')->where('id', (int) $co['payment']['id'])->get()->getRowArray();

        return $co;
    }

    public function testXenditWebhookRejectsInvalidTokenAndProcessesPaidIdempotently(): void
    {
        $co  = $this->checkoutXenditStub();
        $ref = $co['payment']['payment_reference'];
        $amt = (float) $co['payment']['amount'];

        $payload = [
            'id'              => $co['payment']['gateway_reference'],
            'external_id'     => $ref,
            'status'          => 'PAID',
            'amount'          => $amt,
            'paid_amount'     => $amt,
            'currency'        => 'IDR',
            'payment_channel' => 'QRIS',
            'paid_at'         => now_wib()->toDateTimeString(),
        ];
        $raw = json_encode($payload);

        // Wrong token -> 401
        $this->postXenditWebhook($raw, 'wrong_token')->assertStatus(401);

        // Valid token -> 200 PAID
        $ok = $this->postXenditWebhook($raw, self::TEST_WEBHOOK_TOKEN);
        $ok->assertStatus(200);
        $ok->assertJSONFragment(['order_status' => 'PAID']);

        // Duplicate callback -> 200 duplicate
        $dup = $this->postXenditWebhook($raw, self::TEST_WEBHOOK_TOKEN);
        $dup->assertStatus(200);
        $dup->assertJSONFragment(['message' => 'duplicate']);

        $order = $this->db->table('orders')->where('id', (int) $co['order']['id'])->get()->getRowArray();
        $pay   = $this->db->table('payments')->where('id', (int) $co['payment']['id'])->get()->getRowArray();
        $pc    = $this->db->table('pickup_codes')->where('order_id', (int) $co['order']['id'])->get()->getRowArray();

        $this->assertSame('PAID', $order['status']);
        $this->assertSame('PAID', $pay['status']);
        $this->assertSame('VALID', $pc['status']);
    }

    public function testXenditExpiredWebhookMarksAttemptFailedAndLatePaymentCreatesAdminRefund(): void
    {
        Time::setTestNow('2026-12-11 10:00:00', 'Asia/Jakarta');
        $co  = $this->checkoutXenditStub();
        $ref = $co['payment']['payment_reference'];
        $amt = (float) $co['payment']['amount'];

        // 1. Xendit EXPIRED webhook -> payment FAILED
        $rawExp = json_encode([
            'id'          => $co['payment']['gateway_reference'],
            'external_id' => $ref,
            'status'      => 'EXPIRED',
            'amount'      => $amt,
            'currency'    => 'IDR',
        ]);
        $this->postXenditWebhook($rawExp, self::TEST_WEBHOOK_TOKEN)->assertStatus(200);
        $pay = $this->db->table('payments')->where('id', (int) $co['payment']['id'])->get()->getRowArray();
        $this->assertSame('FAILED', $pay['status']);

        // 2. Late PAID webhook -> REFUND_PENDING visible to SUPER_ADMIN, blocked for MERCHANT
        $rawLate = json_encode([
            'id'          => $co['payment']['gateway_reference'],
            'external_id' => $ref,
            'status'      => 'PAID',
            'amount'      => $amt,
            'paid_amount' => $amt,
            'currency'    => 'IDR',
            'paid_at'     => '2026-12-11 10:25:00',
        ]);
        $this->postXenditWebhook($rawLate, self::TEST_WEBHOOK_TOKEN)->assertStatus(200);

        $payAfter = $this->db->table('payments')->where('id', (int) $co['payment']['id'])->get()->getRowArray();
        $this->assertSame('REFUND_PENDING', $payAfter['status']);

        $adminRefunds = $this->getAs('admin@foodorder.test', '/admin/refunds');
        $adminRefunds->assertStatus(200);
        $list = json_decode($adminRefunds->getJSON(), true);
        $this->assertCount(1, $list);
        $this->assertSame('XENDIT', $list[0]['payment_method']);

        // Merchant cannot process online Xendit refund -> 403
        $this->postAs('merchant1@foodorder.test', '/merchant/refunds/' . $list[0]['id'] . '/process')
            ->assertStatus(403);
    }
}
