<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $role = $this->db->table('roles')->where('name', 'SUPER_ADMIN')->get()->getRowArray();
        if (! $role) {
            return;
        }

        $exists = $this->db->table('users')->where('email', 'admin@foodorder.test')->countAllResults();
        if ($exists === 0) {
            $now = now_wib()->toDateTimeString();
            $this->db->table('users')->insert([
                'role_id'       => $role['id'],
                'name'          => 'Super Admin (contoh)',
                'email'         => 'admin@foodorder.test',
                'phone'         => '080000000001',
                'password_hash' => password_hash('password123', PASSWORD_BCRYPT),
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }
    }
}
