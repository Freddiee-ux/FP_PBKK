<?php

namespace App\Models;

use CodeIgniter\Model;

class MenuModel extends Model
{
    protected $table         = 'menus';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'merchant_id', 'category_id', 'name', 'slug', 'price', 'photo',
        'description', 'prep_minutes', 'default_daily_stock', 'is_active', 'archived_at',
    ];
}
