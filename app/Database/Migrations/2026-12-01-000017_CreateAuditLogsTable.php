<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAuditLogsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'actor_user_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'event_type'    => ['type' => 'VARCHAR', 'constraint' => 50],
            'entity_type'   => ['type' => 'VARCHAR', 'constraint' => 50],
            'entity_id'     => ['type' => 'INT', 'unsigned' => true],
            'old_value'     => ['type' => 'LONGTEXT', 'null' => true],
            'new_value'     => ['type' => 'LONGTEXT', 'null' => true],
            'ip_address'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['entity_type', 'entity_id']);
        $this->forge->addKey(['event_type', 'created_at']);
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->createTable('audit_logs', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('audit_logs', true);
    }
}
