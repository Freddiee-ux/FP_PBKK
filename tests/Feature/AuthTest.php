<?php

namespace Tests\Feature;

use CodeIgniter\Security\Exceptions\SecurityException;
use Tests\Support\ApiTestCase;

class AuthTest extends ApiTestCase
{
    public function testAc01RegisterValidAndDuplicateEmail(): void
    {
        $res = $this->postAs(null, '/register', [
            'name'     => 'Budi Santoso',
            'email'    => 'budi@example.com',
            'phone'    => '081234567890',
            'password' => 'rahasia123',
        ]);
        $res->assertStatus(201);

        $user = $this->userByEmail('budi@example.com');
        $this->assertSame('CUSTOMER', $user['role_name']);
        $this->assertStringStartsWith('$2y$', $user['password_hash']);

        $dup = $this->postAs(null, '/register', [
            'name'     => 'Budi Lain',
            'email'    => 'budi@example.com',
            'phone'    => '081234567891',
            'password' => 'rahasia123',
        ]);
        $dup->assertStatus(422);
        $dup->assertJSONFragment(['message' => 'Email sudah terdaftar']);
    }

    public function testAc02LoginThrottleAndLogoutCsrf(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $res = $this->postAs(null, '/login', [
                'email'    => 'customer1@foodorder.test',
                'password' => 'salah_terus',
            ]);
            $res->assertStatus(401);
        }

        // 6th attempt must be rejected even with the correct password
        $sixth = $this->postAs(null, '/login', [
            'email'    => 'customer1@foodorder.test',
            'password' => 'password123',
        ]);
        $sixth->assertStatus(429);
        $sixth->assertJSONFragment(['message' => 'Terlalu banyak percobaan, tunggu sebentar']);

        // GET /logout -> 404
        try {
            $getLogout = $this->get('/logout');
            $getLogout->assertStatus(404);
        } catch (\CodeIgniter\Exceptions\PageNotFoundException $e) {
            $this->assertSame(404, $e->getCode());
        }

        // POST /logout without CSRF -> 403 (SecurityException with code 403)
        try {
            $noCsrf = $this->withSession(['user_id' => 1, 'csrf_test_name' => $this->csrfToken])
                ->post('/logout');
            $noCsrf->assertStatus(403);
        } catch (SecurityException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // POST /logout with valid CSRF -> 200
        $ok = $this->postAs('customer1@foodorder.test', '/logout');
        $ok->assertStatus(200);
    }

    public function testAc03DeactivatedUserKickedOnNextRequestAndLoginRejected(): void
    {
        $cust = $this->userByEmail('customer1@foodorder.test');

        // Active user can access /me
        $ok = $this->getAs('customer1@foodorder.test', '/me');
        $ok->assertStatus(200);

        // Deactivate user in DB
        $this->db->table('users')->where('id', $cust['id'])->update(['is_active' => 0]);

        // Next request redirects to /login with flash message
        $kicked = $this->getAs('customer1@foodorder.test', '/me');
        $kicked->assertRedirectTo('/login');
        $this->assertSame('Akun Anda dinonaktifkan', session()->getFlashdata('error'));

        // Subsequent login is rejected
        $login = $this->postAs(null, '/login', [
            'email'    => 'customer1@foodorder.test',
            'password' => 'password123',
        ]);
        $login->assertStatus(403);
        $login->assertJSONFragment(['message' => 'Akun nonaktif']);
    }
}
