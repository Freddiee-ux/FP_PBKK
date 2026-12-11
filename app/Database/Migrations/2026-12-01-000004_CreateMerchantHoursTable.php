<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMerchantHoursTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'merchant_id' => ['type' => 'INT', 'unsigned' => true],
            'day_of_week' => ['type' => 'TINYINT', 'unsigned' => true],
            'open_time'   => ['type' => 'TIME'],
            'close_time'  => ['type' => 'TIME'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['merchant_id', 'day_of_week']);
        $this->forge->addForeignKey('merchant_id', 'merchants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('merchant_hours', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('merchant_hours', true);
    }
}
