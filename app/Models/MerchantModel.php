<?php

namespace App\Models;

use CodeIgniter\Model;

class MerchantModel extends Model
{
    protected $table         = 'merchants';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'owner_user_id', 'name', 'slug', 'logo', 'description', 'stall_number', 'is_open', 'status',
    ];
}
