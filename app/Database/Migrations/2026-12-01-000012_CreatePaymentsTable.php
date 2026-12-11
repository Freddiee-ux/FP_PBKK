<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePaymentsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'order_id'          => ['type' => 'INT', 'unsigned' => true],
            'attempt_no'        => ['type' => 'INT', 'unsigned' => true],
            'payment_reference' => ['type' => 'VARCHAR', 'constraint' => 64],
            'method'            => ['type' => 'VARCHAR', 'constraint' => 20],
            'gateway_reference' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'amount'            => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 30],
            'expires_at'        => ['type' => 'DATETIME'],
            'paid_at'           => ['type' => 'DATETIME', 'null' => true],
            'confirmed_by'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'failure_reason'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('payment_reference');
        $this->forge->addUniqueKey(['order_id', 'attempt_no']);
        $this->forge->addKey('status');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('confirmed_by', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('payments', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('payments', true);
    }
}
