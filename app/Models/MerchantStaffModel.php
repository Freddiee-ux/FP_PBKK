<?php

namespace App\Models;

use CodeIgniter\Model;

class MerchantStaffModel extends Model
{
    protected $table         = 'merchant_staff';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['merchant_id', 'user_id'];
}
