<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateOrderItemsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'order_id'     => ['type' => 'INT', 'unsigned' => true],
            'menu_id'      => ['type' => 'INT', 'unsigned' => true],
            'inventory_id' => ['type' => 'INT', 'unsigned' => true],
            'menu_name'    => ['type' => 'VARCHAR', 'constraint' => 120],
            'unit_price'   => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'quantity'     => ['type' => 'INT', 'unsigned' => true],
            'note'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'line_total'   => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('menu_id', 'menus', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('inventory_id', 'menu_inventory_daily', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('order_items', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('order_items', true);
    }
}
