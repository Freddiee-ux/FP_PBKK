<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateOrdersTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'order_code'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'customer_id'     => ['type' => 'INT', 'unsigned' => true],
            'merchant_id'     => ['type' => 'INT', 'unsigned' => true],
            'stock_date'      => ['type' => 'DATE'],
            'subtotal'        => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'service_fee'     => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => '0.00'],
            'total_amount'    => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'payment_method'  => ['type' => 'VARCHAR', 'constraint' => 20],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 35],
            'expired_at'      => ['type' => 'DATETIME'],
            'paid_at'         => ['type' => 'DATETIME', 'null' => true],
            'ready_at'        => ['type' => 'DATETIME', 'null' => true],
            'completed_at'    => ['type' => 'DATETIME', 'null' => true],
            'cancelled_at'    => ['type' => 'DATETIME', 'null' => true],
            'rejected_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('order_code');
        $this->forge->addKey(['merchant_id', 'status', 'created_at']);
        $this->forge->addKey(['customer_id', 'created_at']);
        $this->forge->addKey(['status', 'expired_at']);
        $this->forge->addKey(['status', 'ready_at']);
        $this->forge->addForeignKey('customer_id', 'users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('merchant_id', 'merchants', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('orders', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('orders', true);
    }
}
