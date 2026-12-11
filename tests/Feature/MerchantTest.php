<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

class MerchantTest extends ApiTestCase
{
    public function testAc06AdminCreateAndArchiveMerchant(): void
    {
        $res = $this->postAs('admin@foodorder.test', '/admin/merchants', [
            'name'           => 'Warung Soto Baru (contoh)',
            'stall_number'   => 'C-03',
            'owner_name'     => 'Pak Soto',
            'owner_email'    => 'soto@foodorder.test',
            'owner_phone'    => '081234000999',
            'owner_password' => 'password123',
        ]);
        $res->assertStatus(201);
        $merchant = json_decode($res->getJSON(), true);

        // Owner can log in and open merchant profile
        $login = $this->postAs(null, '/login', [
            'email'    => 'soto@foodorder.test',
            'password' => 'password123',
        ]);
        $login->assertStatus(200);
        $this->getAs('soto@foodorder.test', '/merchant/profile')->assertStatus(200);

        // 7 default hours created
        $this->assertSame(7, $this->db->table('merchant_hours')->where('merchant_id', $merchant['id'])->countAllResults());

        // Archive merchant
        $arch = $this->postAs('admin@foodorder.test', '/admin/merchants/' . $merchant['id'] . '/archive');
        $arch->assertStatus(200);
        $arch->assertJSONFragment(['status' => 'ARCHIVED']);

        // Archived merchant owner can no longer access merchant panel (403)
        $this->getAs('soto@foodorder.test', '/merchant/profile')->assertStatus(403);
    }

    public function testAc08StaffAddRemoveAndDuplicateRejected(): void
    {
        // Merchant 1 adds a new staff
        $add = $this->postAs('merchant1@foodorder.test', '/merchant/staff', [
            'name'     => 'Kasir Baru',
            'email'    => 'kasirbaru@foodorder.test',
            'phone'    => '081200001111',
            'password' => 'password123',
        ]);
        $add->assertStatus(201);
        $staff = json_decode($add->getJSON(), true);

        // New staff can open inventory
        $this->getAs('kasirbaru@foodorder.test', '/merchant/inventory')->assertStatus(200);

        // Merchant 2 trying to add the same staff is rejected
        $dup = $this->postAs('merchant2@foodorder.test', '/merchant/staff', [
            'name'     => 'Kasir Baru',
            'email'    => 'kasirbaru@foodorder.test',
            'password' => 'password123',
        ]);
        $dup->assertStatus(422);

        // Merchant 1 removes staff -> next request is 403
        $this->deleteAs('merchant1@foodorder.test', '/merchant/staff/' . $staff['user_id'])->assertStatus(200);
        $this->getAs('kasirbaru@foodorder.test', '/merchant/inventory')->assertStatus(403);
    }

    public function testAdminDeactivateAndActivateUser(): void
    {
        $cust = $this->userByEmail('customer1@foodorder.test');

        $deact = $this->postAs('admin@foodorder.test', '/admin/users/' . $cust['id'] . '/deactivate');
        $deact->assertStatus(200);
        $deact->assertJSONFragment(['is_active' => 0]);

        $act = $this->postAs('admin@foodorder.test', '/admin/users/' . $cust['id'] . '/activate');
        $act->assertStatus(200);
        $act->assertJSONFragment(['is_active' => 1]);
    }
}
