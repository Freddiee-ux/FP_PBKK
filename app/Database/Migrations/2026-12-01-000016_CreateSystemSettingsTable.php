<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSystemSettingsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'setting_key' => ['type' => 'VARCHAR', 'constraint' => 80],
            'value'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'value_type'  => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'string'],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'updated_by'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('setting_key');
        $this->forge->addForeignKey('updated_by', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('system_settings', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('system_settings', true);
    }
}
