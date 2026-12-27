<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_REQUESTER = 'requester';
    public const ROLE_PROCUREMENT = 'procurement';
    public const ROLE_APPROVER = 'approver';
    public const ROLE_WAREHOUSE = 'warehouse';
    public const ROLE_FINANCE = 'finance';
    public const ROLE_AUDITOR = 'auditor';

    protected $fillable = [
        'nip',
        'name',
        'email',
        'role',
        'department',
        'job_title',
        'approval_limit',
        'is_active',
        'password',
        'password_changed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'failed_login_attempts',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'approval_limit' => 'decimal:2',
            'is_active' => 'boolean',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function hasRole(string|array $roles): bool
    {
        $roleList = is_array($roles) ? $roles : [$roles];
        return in_array($this->role, $roleList, true);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
