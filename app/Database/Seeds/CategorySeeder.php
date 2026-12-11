<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $now = now_wib()->toDateTimeString();
        $categories = [
            ['Makanan', 'makanan', 1],
            ['Minuman', 'minuman', 2],
            ['Camilan', 'camilan', 3],
        ];

        foreach ($categories as [$name, $slug, $order]) {
            $exists = $this->db->table('menu_categories')->where('slug', $slug)->countAllResults();
            if ($exists === 0) {
                $this->db->table('menu_categories')->insert([
                    'name'       => $name,
                    'slug'       => $slug,
                    'sort_order' => $order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
}
