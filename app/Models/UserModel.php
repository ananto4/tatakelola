<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;

    protected $allowedFields = [
        'employee_id',
        'username',
        'email',
        'password_hash',
        'role',
        'is_active',
        'must_change_password',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
        'last_login_ip',
        'remember_token_hash',
    ];

    protected array $casts = [
        'id'                    => 'integer',
        'employee_id'           => '?integer',
        'is_active'             => 'boolean',
        'must_change_password'  => 'boolean',
        'failed_login_attempts' => 'integer',
    ];

    public function setPassword(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_DEFAULT);
    }

    public function verifyPassword(string $plainPassword, string $passwordHash): bool
    {
        return password_verify($plainPassword, $passwordHash);
    }
}