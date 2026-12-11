<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now_wib()->toDateTimeString();
        foreach (['SUPER_ADMIN', 'MERCHANT', 'STAFF', 'CUSTOMER'] as $name) {
            $exists = $this->db->table('roles')->where('name', $name)->countAllResults();
            if ($exists === 0) {
                $this->db->table('roles')->insert([
                    'name'       => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
