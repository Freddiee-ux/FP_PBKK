<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePaymentLogsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'payment_id'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'gateway_event_id' => ['type' => 'VARCHAR', 'constraint' => 100],
            'event_type'       => ['type' => 'VARCHAR', 'constraint' => 50],
            'payload'          => ['type' => 'LONGTEXT', 'null' => true],
            'signature_valid'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'result'           => ['type' => 'VARCHAR', 'constraint' => 100],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('gateway_event_id');
        $this->forge->addForeignKey('payment_id', 'payments', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('payment_logs', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('payment_logs', true);
    }
}
