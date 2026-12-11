<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $now   = now_wib()->toDateTimeString();
        $roles = [];
        foreach ($this->db->table('roles')->get()->getResultArray() as $r) {
            $roles[$r['name']] = (int) $r['id'];
        }
        $catMakanan = (int) $this->db->table('menu_categories')->where('slug', 'makanan')->get()->getRowArray()['id'];
        $catMinuman = (int) $this->db->table('menu_categories')->where('slug', 'minuman')->get()->getRowArray()['id'];

        $pw = password_hash('password123', PASSWORD_BCRYPT);

        $tenants = [
            [
                'owner' => ['Pemilik Warung A (contoh)', 'merchant1@foodorder.test', '080000000011'],
                'staff' => ['Staf Warung A (contoh)', 'staff1@foodorder.test', '080000000021'],
                'merchant' => ['Warung Nusantara (contoh)', 'warung-nusantara', 'Kios A-01'],
                'menus' => [
                    ['Nasi Goreng Spesial (contoh)', 'nasi-goreng-spesial', '15000.00', $catMakanan, 10, 20],
                    ['Es Teh Manis (contoh)', 'es-teh-manis', '12000.00', $catMinuman, 5, 20],
                ],
            ],
            [
                'owner' => ['Pemilik Warung B (contoh)', 'merchant2@foodorder.test', '080000000012'],
                'staff' => ['Staf Warung B (contoh)', 'staff2@foodorder.test', '080000000022'],
                'merchant' => ['Kedai Bakso Maju (contoh)', 'kedai-bakso-maju', 'Kios B-02'],
                'menus' => [
                    ['Bakso Urat (contoh)', 'bakso-urat', '15000.00', $catMakanan, 10, 20],
                    ['Es Jeruk (contoh)', 'es-jeruk', '12000.00', $catMinuman, 5, 20],
                ],
            ],
        ];

        foreach ($tenants as $t) {
            if ($this->db->table('merchants')->where('slug', $t['merchant'][1])->countAllResults() > 0) {
                continue;
            }

            $this->db->table('users')->insert([
                'role_id'       => $roles['MERCHANT'],
                'name'          => $t['owner'][0],
                'email'         => $t['owner'][1],
                'phone'         => $t['owner'][2],
                'password_hash' => $pw,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $ownerId = (int) $this->db->insertID();

            $this->db->table('merchants')->insert([
                'owner_user_id' => $ownerId,
                'name'          => $t['merchant'][0],
                'slug'          => $t['merchant'][1],
                'description'   => 'Tenant contoh untuk pengujian',
                'stall_number'  => $t['merchant'][2],
                'is_open'       => 1,
                'status'        => 'ACTIVE',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $merchantId = (int) $this->db->insertID();

            for ($day = 0; $day <= 6; $day++) {
                $this->db->table('merchant_hours')->insert([
                    'merchant_id' => $merchantId,
                    'day_of_week' => $day,
                    'open_time'   => '00:00:00',
                    'close_time'  => '23:59:59',
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            $this->db->table('users')->insert([
                'role_id'       => $roles['STAFF'],
                'name'          => $t['staff'][0],
                'email'         => $t['staff'][1],
                'phone'         => $t['staff'][2],
                'password_hash' => $pw,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $staffId = (int) $this->db->insertID();

            $this->db->table('merchant_staff')->insert([
                'merchant_id' => $merchantId,
                'user_id'     => $staffId,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);

            foreach ($t['menus'] as [$mName, $mSlug, $price, $catId, $prep, $stock]) {
                $this->db->table('menus')->insert([
                    'merchant_id'         => $merchantId,
                    'category_id'         => $catId,
                    'name'                => $mName,
                    'slug'                => $mSlug,
                    'price'               => $price,
                    'description'         => 'Menu contoh',
                    'prep_minutes'        => $prep,
                    'default_daily_stock' => $stock,
                    'is_active'           => 1,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
            }
        }

        $customers = [
            ['Pelanggan Satu (contoh)', 'customer1@foodorder.test', '080000000101'],
            ['Pelanggan Dua (contoh)', 'customer2@foodorder.test', '080000000102'],
        ];
        foreach ($customers as [$cName, $cEmail, $cPhone]) {
            if ($this->db->table('users')->where('email', $cEmail)->countAllResults() === 0) {
                $this->db->table('users')->insert([
                    'role_id'       => $roles['CUSTOMER'],
                    'name'          => $cName,
                    'email'         => $cEmail,
                    'phone'         => $cPhone,
                    'password_hash' => $pw,
                    'is_active'     => 1,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            }
        }
    }
}
