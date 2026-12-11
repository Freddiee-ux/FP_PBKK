<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMenusTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'merchant_id'         => ['type' => 'INT', 'unsigned' => true],
            'category_id'         => ['type' => 'INT', 'unsigned' => true],
            'name'                => ['type' => 'VARCHAR', 'constraint' => 120],
            'slug'                => ['type' => 'VARCHAR', 'constraint' => 140],
            'price'               => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'photo'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'description'         => ['type' => 'TEXT', 'null' => true],
            'prep_minutes'        => ['type' => 'INT', 'unsigned' => true, 'default' => 10],
            'default_daily_stock' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'is_active'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'archived_at'         => ['type' => 'DATETIME', 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['merchant_id', 'slug']);
        $this->forge->addKey(['merchant_id', 'is_active']);
        $this->forge->addForeignKey('merchant_id', 'merchants', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('category_id', 'menu_categories', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('menus', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('menus', true);
    }
}
