<?php

namespace App\Models;

use CodeIgniter\Model;

class MerchantHourModel extends Model
{
    protected $table         = 'merchant_hours';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['merchant_id', 'day_of_week', 'open_time', 'close_time'];
}
