<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPaymentUrlToPayments extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('payment_url', 'payments')) {
            $this->forge->addColumn('payments', [
                'payment_url' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 512,
                    'null'       => true,
                    'after'      => 'gateway_reference',
                ],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('payment_url', 'payments')) {
            $this->forge->dropColumn('payments', 'payment_url');
        }
    }
}
