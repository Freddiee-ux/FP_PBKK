<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

class AccessControlTest extends ApiTestCase
{
    public function testAc04RoleMatrixForImplementedRoutes(): void
    {
        // Guest redirected to /login
        $this->get('/admin/merchants')->assertRedirectTo('/login');
        $this->get('/merchant/menus')->assertRedirectTo('/login');
        $this->get('/merchant/inventory')->assertRedirectTo('/login');

        // Super Admin routes
        $this->getAs('admin@foodorder.test', '/admin/merchants')->assertStatus(200);
        $this->getAs('merchant1@foodorder.test', '/admin/merchants')->assertStatus(403);
        $this->getAs('staff1@foodorder.test', '/admin/merchants')->assertStatus(403);
        $this->getAs('customer1@foodorder.test', '/admin/merchants')->assertStatus(403);

        // Merchant-only routes (menus, profile, staff)
        $this->getAs('merchant1@foodorder.test', '/merchant/menus')->assertStatus(200);
        $this->getAs('staff1@foodorder.test', '/merchant/menus')->assertStatus(403);
        $this->getAs('admin@foodorder.test', '/merchant/menus')->assertStatus(403);
        $this->getAs('customer1@foodorder.test', '/merchant/menus')->assertStatus(403);

        // Merchant + Staff routes (inventory)
        $this->getAs('merchant1@foodorder.test', '/merchant/inventory')->assertStatus(200);
        $this->getAs('staff1@foodorder.test', '/merchant/inventory')->assertStatus(200);
        $this->getAs('admin@foodorder.test', '/merchant/inventory')->assertStatus(403);
        $this->getAs('customer1@foodorder.test', '/merchant/inventory')->assertStatus(403);

        // Admin read-only tenant overview
        $m1 = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $this->getAs('admin@foodorder.test', '/admin/merchants/' . $m1['id'])->assertStatus(200);
    }

    public function testAc05CrossTenantIsolationReturns404WithoutMutation(): void
    {
        $m2     = $this->db->table('merchants')->where('slug', 'kedai-bakso-maju')->get()->getRowArray();
        $m2Menu = $this->db->table('menus')->where('merchant_id', $m2['id'])->get()->getRowArray();
        $staff2 = $this->userByEmail('staff2@foodorder.test');

        // Merchant 1 tries to read/update/archive Merchant 2's menu -> 404
        $this->getAs('merchant1@foodorder.test', '/merchant/menus/' . $m2Menu['id'])->assertStatus(404);
        $this->putAs('merchant1@foodorder.test', '/merchant/menus/' . $m2Menu['id'], ['price' => 1])->assertStatus(404);
        $this->postAs('merchant1@foodorder.test', '/merchant/menus/' . $m2Menu['id'] . '/archive')->assertStatus(404);

        // Merchant 1 / Staff 1 tries to adjust Merchant 2's inventory -> 404
        $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $m2Menu['id'], ['daily_stock' => 99])->assertStatus(404);
        $this->putAs('staff1@foodorder.test', '/merchant/inventory/' . $m2Menu['id'], ['daily_stock' => 99])->assertStatus(404);

        // Merchant 1 tries to remove Merchant 2's staff -> 404
        $this->deleteAs('merchant1@foodorder.test', '/merchant/staff/' . $staff2['id'])->assertStatus(404);

        // Verify Merchant 2's menu & staff untouched
        $freshMenu = $this->db->table('menus')->where('id', $m2Menu['id'])->get()->getRowArray();
        $this->assertSame($m2Menu['price'], $freshMenu['price']);
        $this->assertNull($freshMenu['archived_at']);
        $this->assertSame(1, $this->db->table('merchant_staff')->where('user_id', $staff2['id'])->countAllResults());
    }
}
