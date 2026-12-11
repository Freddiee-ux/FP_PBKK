<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateMerchantsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'owner_user_id' => ['type' => 'INT', 'unsigned' => true],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 120],
            'slug'          => ['type' => 'VARCHAR', 'constraint' => 140],
            'logo'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'description'   => ['type' => 'TEXT', 'null' => true],
            'stall_number'  => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'is_open'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'ACTIVE'],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('owner_user_id');
        $this->forge->addUniqueKey('slug');
        $this->forge->addForeignKey('owner_user_id', 'users', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('merchants', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('merchants', true);
    }
}
