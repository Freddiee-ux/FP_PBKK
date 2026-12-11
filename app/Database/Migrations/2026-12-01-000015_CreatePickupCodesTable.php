<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePickupCodesTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'order_id'   => ['type' => 'INT', 'unsigned' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 12],
            'qr_token'   => ['type' => 'VARCHAR', 'constraint' => 64],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 15],
            'used_at'    => ['type' => 'DATETIME', 'null' => true],
            'used_by'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('order_id');
        $this->forge->addUniqueKey('code');
        $this->forge->addUniqueKey('qr_token');
        $this->forge->addForeignKey('order_id', 'orders', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('used_by', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('pickup_codes', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('pickup_codes', true);
    }
}
