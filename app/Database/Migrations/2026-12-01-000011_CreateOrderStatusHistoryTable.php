<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateOrderStatusHistoryTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'order_id'      => ['type' => 'INT', 'unsigned' => true],
            'from_status'   => ['type' => 'VARCHAR', 'constraint' => 35, 'null' => true],
            'to_status'     => ['type' => 'VARCHAR', 'constraint' => 35],
            'actor_user_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'reason'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['order_id', 'created_at']);
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('order_status_history', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('order_status_history', true);
    }
}
