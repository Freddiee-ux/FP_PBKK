<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMenuInventoryDailyTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'menu_id'      => ['type' => 'INT', 'unsigned' => true],
            'stock_date'   => ['type' => 'DATE'],
            'daily_stock'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'reserved_qty' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'sold_qty'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'waste_qty'    => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['menu_id', 'stock_date']);
        $this->forge->addKey('stock_date');
        $this->forge->addForeignKey('menu_id', 'menus', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('menu_inventory_daily', true, ['ENGINE' => 'InnoDB']);

        $this->db->query(
            'ALTER TABLE menu_inventory_daily ADD CONSTRAINT chk_inventory_total CHECK (reserved_qty + sold_qty + waste_qty <= daily_stock)'
        );
    }

    public function down(): void
    {
        $this->forge->dropTable('menu_inventory_daily', true);
    }
}
