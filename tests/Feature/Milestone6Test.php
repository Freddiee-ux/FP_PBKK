<?php

namespace Tests\Feature;

use CodeIgniter\I18n\Time;
use Tests\Support\ApiTestCase;

class Milestone6Test extends ApiTestCase
{
    public function testAc36DashboardMerchantAndAdminMatchSql(): void
    {
        Time::setTestNow('2026-12-11 10:00:00', 'Asia/Jakarta');

        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->orderBy('id', 'ASC')->get()->getRowArray();
        $mid  = (int) $menu['id'];

        // 1. Paid order (included in revenue)
        $o1 = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => $mid, 'quantity' => 2]],
        ])->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/pay/' . $o1['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->assertStatus(200);

        // 2. Rejected order (excluded from revenue, creates pending online refund)
        $o2 = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => $mid, 'quantity' => 1]],
        ])->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/pay/' . $o2['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->assertStatus(200);
        $this->postAs('staff1@foodorder.test', '/kitchen/orders/' . $o2['order']['id'] . '/reject', ['reason' => 'Bahan habis'])->assertStatus(200);

        // 3. Cash order pending confirmation (active order, not revenue)
        $this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'CASH',
            'items'          => [['menu_id' => $mid, 'quantity' => 1]],
        ])->assertStatus(201);

        // RBAC check
        $this->getAs('staff1@foodorder.test', '/merchant/dashboard')->assertStatus(403);
        $this->getAs('customer1@foodorder.test', '/admin/dashboard')->assertStatus(403);

        // Merchant dashboard
        $mRes  = $this->getAs('merchant1@foodorder.test', '/merchant/dashboard');
        $mRes->assertStatus(200);
        $mData = json_decode($mRes->getJSON(), true);

        $expectedMerchantRev = (float) $this->db->query(
            "SELECT COALESCE(SUM(total_amount), 0) AS rev FROM orders WHERE merchant_id = ? "
            . "AND status IN ('PAID', 'PROCESSING', 'READY', 'COMPLETED', 'NOT_COLLECTED') "
            . "AND paid_at >= '2026-12-11 00:00:00' AND paid_at <= '2026-12-11 23:59:59'",
            [$m1['id']]
        )->getRowArray()['rev'];

        $this->assertSame($expectedMerchantRev, (float) $mData['today_revenue']);
        $this->assertSame(1, $mData['active_orders_by_status']['PAID']);
        $this->assertSame(1, $mData['active_orders_by_status']['PENDING_CASH_CONFIRMATION']);
        $this->assertNotEmpty($mData['top_menus_today']);

        // Admin dashboard
        $aRes  = $this->getAs('admin@foodorder.test', '/admin/dashboard');
        $aRes->assertStatus(200);
        $aData = json_decode($aRes->getJSON(), true);

        $expectedAdminRev = (float) $this->db->query(
            "SELECT COALESCE(SUM(total_amount), 0) AS rev FROM orders "
            . "WHERE status IN ('PAID', 'PROCESSING', 'READY', 'COMPLETED', 'NOT_COLLECTED') "
            . "AND paid_at >= '2026-12-11 00:00:00' AND paid_at <= '2026-12-11 23:59:59'"
        )->getRowArray()['rev'];

        $this->assertSame($expectedAdminRev, (float) $aData['today_revenue']);
        $this->assertSame(1, $aData['pending_online_refunds']);
    }

    public function testAc37ReportsJsonCsvAndPdfWithFormulaGuard(): void
    {
        Time::setTestNow('2026-12-11 10:30:00', 'Asia/Jakarta');

        $cat = $this->db->table('menu_categories')->where('slug', 'makanan')->get()->getRowArray();
        $m1  = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $m2  = $this->db->table('merchants')->where('slug', 'kedai-bakso-maju')->get()->getRowArray();

        // Create menu whose name starts with '=' to test CSV formula injection guard
        $created = json_decode($this->postAs('merchant1@foodorder.test', '/merchant/menus', [
            'category_id'         => $cat['id'],
            'name'                => '=SUM(1,2) Nasi Spesial',
            'price'               => '15000',
            'default_daily_stock' => '20',
        ])->getJSON(), true);
        $formulaMenuId = (int) $created['id'];

        // Checkout & pay 2 portions
        $o = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => $formulaMenuId, 'quantity' => 2]],
        ])->getJSON(), true);
        $this->postAs('customer1@foodorder.test', '/pay/' . $o['payment']['payment_reference'] . '/simulate', ['action' => 'PAY'])->assertStatus(200);

        // Verify all 6 report endpoints return 200
        foreach (['sales_by_tenant', 'sales_by_menu', 'payments', 'unfulfilled_orders', 'refunds', 'daily_inventory'] as $type) {
            $this->getAs('admin@foodorder.test', "/admin/reports/{$type}?from=2026-12-11&to=2026-12-11&date=2026-12-11")
                ->assertStatus(200);
        }

        // Merchant report isolates to own tenant even if merchant_id query param is forged
        $mRep = json_decode(
            $this->getAs('merchant1@foodorder.test', '/merchant/reports/sales_by_tenant?from=2026-12-11&to=2026-12-11&merchant_id=' . $m2['id'])->getJSON(),
            true
        );
        $this->assertCount(1, $mRep['rows']);
        $this->assertSame($m1['name'], $mRep['rows'][0]['merchant_name']);

        // CSV export: UTF-8 BOM + semicolon + quoted '=' formula
        $csvRes = $this->getAs('admin@foodorder.test', '/admin/reports/sales_by_menu?from=2026-12-11&to=2026-12-11&format=csv');
        $csvRes->assertStatus(200);
        $csvBody = $csvRes->response()->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvBody);
        $this->assertStringContainsString(';', $csvBody);
        $this->assertStringContainsString("'=SUM(1,2) Nasi Spesial", $csvBody);

        // PDF export starts with %PDF
        $pdfRes = $this->getAs('admin@foodorder.test', '/admin/reports/sales_by_tenant?from=2026-12-11&to=2026-12-11&format=pdf');
        $pdfRes->assertStatus(200);
        $this->assertStringStartsWith('%PDF', $pdfRes->response()->getBody());
    }

    public function testAc38AuditLogEndpointFiltersAndNoSecrets(): void
    {
        Time::setTestNow('2026-12-11 11:00:00', 'Asia/Jakarta');

        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->orderBy('id', 'ASC')->get()->getRowArray();

        // 1. Update menu price
        $this->putAs('merchant1@foodorder.test', '/merchant/menus/' . $menu['id'], ['price' => 18000])->assertStatus(200);

        // 2. Adjust inventory
        $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $menu['id'], ['daily_stock' => 25])->assertStatus(200);

        // 3. Update setting
        $this->putAs('admin@foodorder.test', '/admin/settings', ['service_fee' => 2500])->assertStatus(200);

        // Filter audit logs by event_type
        $res = $this->getAs('admin@foodorder.test', '/admin/audit-logs?event_type=SETTING_CHANGED');
        $res->assertStatus(200);
        $data = json_decode($res->getJSON(), true);
        $this->assertGreaterThanOrEqual(1, $data['total']);
        $this->assertSame('SETTING_CHANGED', $data['items'][0]['event_type']);

        // Non-admin blocked (403)
        $this->getAs('merchant1@foodorder.test', '/admin/audit-logs')->assertStatus(403);

        // Verify no sensitive keys stored in audit_logs
        $allLogs = $this->db->table('audit_logs')->get()->getResultArray();
        $this->assertNotEmpty($allLogs);
        foreach ($allLogs as $log) {
            $blob = strtolower((string) $log['old_value'] . ' ' . (string) $log['new_value']);
            $this->assertStringNotContainsString('password_hash', $blob);
            $this->assertStringNotContainsString('csrf', $blob);
            $this->assertStringNotContainsString('qr_token', $blob);
        }
    }

    public function testAc39SettingsUpdateAndCategoryCrud(): void
    {
        Time::setTestNow('2026-12-11 11:30:00', 'Asia/Jakarta');

        $m1   = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->orderBy('id', 'ASC')->get()->getRowArray();

        // Old order uses service_fee = 2000 (from ApiTestCase setUp)
        $oldOrder = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 1]],
        ])->getJSON(), true);
        $this->assertSame('2000.00', number_format((float) $oldOrder['order']['service_fee'], 2, '.', ''));

        // Admin updates service_fee to 3000
        $this->putAs('admin@foodorder.test', '/admin/settings', ['service_fee' => 3000])->assertStatus(200);

        // New order uses 3000, old order stays 2000
        $newOrder = json_decode($this->postJsonAs('customer1@foodorder.test', '/checkout', [
            'payment_method' => 'ONLINE',
            'items'          => [['menu_id' => (int) $menu['id'], 'quantity' => 1]],
        ])->getJSON(), true);
        $this->assertSame('3000.00', number_format((float) $newOrder['order']['service_fee'], 2, '.', ''));

        $freshOld = $this->db->table('orders')->where('id', $oldOrder['order']['id'])->get()->getRowArray();
        $this->assertSame('2000.00', $freshOld['service_fee']);

        // Category CRUD
        $catRes = $this->postAs('admin@foodorder.test', '/admin/categories', [
            'name'       => 'Jajanan Pasar',
            'sort_order' => 5,
        ]);
        $catRes->assertStatus(201);
        $newCat = json_decode($catRes->getJSON(), true);

        $this->putAs('admin@foodorder.test', '/admin/categories/' . $newCat['id'], ['name' => 'Kue Tradisional'])
            ->assertStatus(200);

        // Unused category can be deleted
        $this->deleteAs('admin@foodorder.test', '/admin/categories/' . $newCat['id'])->assertStatus(200);

        // Used category cannot be deleted (409)
        $usedCat = $this->db->table('menu_categories')->where('slug', 'makanan')->get()->getRowArray();
        $this->deleteAs('admin@foodorder.test', '/admin/categories/' . $usedCat['id'])->assertStatus(409);
    }
}
