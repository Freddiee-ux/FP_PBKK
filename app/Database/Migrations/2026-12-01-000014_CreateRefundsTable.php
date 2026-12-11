<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRefundsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'payment_id'       => ['type' => 'INT', 'unsigned' => true],
            'order_id'         => ['type' => 'INT', 'unsigned' => true],
            'amount'           => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'reason_type'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'reason_note'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20],
            'attempt_count'    => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
            'refund_reference' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'failure_reason'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'processed_by'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'processed_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('payment_id');
        $this->forge->addUniqueKey('refund_reference');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('processed_by', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('refunds', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('refunds', true);
    }
}
