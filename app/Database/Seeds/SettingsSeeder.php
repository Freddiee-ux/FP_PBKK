<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $now = now_wib()->toDateTimeString();
        $rows = [
            ['service_fee', '0', 'decimal', 'Biaya layanan per pesanan (Rp)'],
            ['payment_timeout_minutes', '15', 'int', 'Batas waktu bayar dalam menit'],
            ['not_collected_minutes', '60', 'int', 'Batas waktu ambil pesanan READY dalam menit'],
            ['max_qty_per_item', '10', 'int', 'Maksimal porsi per item di keranjang'],
            ['expiration_last_run_at', '1970-01-01 00:00:00', 'string', 'Waktu terakhir sapuan kedaluwarsa'],
        ];

        foreach ($rows as [$key, $value, $type, $desc]) {
            $exists = $this->db->table('system_settings')->where('setting_key', $key)->countAllResults();
            if ($exists === 0) {
                $this->db->table('system_settings')->insert([
                    'setting_key' => $key,
                    'value'       => $value,
                    'value_type'  => $type,
                    'description' => $desc,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }
    }
}
