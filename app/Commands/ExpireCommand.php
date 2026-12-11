<?php

namespace App\Commands;

use App\Services\ExpirationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ExpireCommand extends BaseCommand
{
    protected $group       = 'FoodOrder';
    protected $name        = 'foodorder:expire';
    protected $description = 'Expire overdue unpaid orders and uncollected READY orders.';

    public function run(array $params)
    {
        $count = (new ExpirationService())->sweep(true, 0);
        CLI::write("Expired/not-collected orders processed: {$count}", 'green');
    }
}
