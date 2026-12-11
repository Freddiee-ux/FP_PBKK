<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table         = 'users';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'role_id', 'name', 'email', 'phone', 'password_hash', 'is_active', 'last_login_at',
    ];
}
