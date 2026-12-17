<?php

declare(strict_types=1);

namespace Modules\Auth\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Auth\Models\Concerns\HasMultiGuardIdentity;
use Modules\Shared\Enums\GuardType;
use Spatie\Permission\Traits\HasRoles;

class Admin extends Authenticatable
{
    use HasMultiGuardIdentity;
    use HasRoles;

    protected $table = 'admins';

    protected string $guard_name = 'admin';

    protected $fillable = [
        'name',
        'email_normalized',
        'phone_e164',
        'password_hash',
        'two_factor_secret',
        'rbac_role',
        'is_active',
        'account_settings',
        'avatar_url',
        'cover_url',
        'deleted_by',
        'delete_reason',
    ];

    protected $hidden = [
        'password_hash',
        'two_factor_secret',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'account_settings' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    public function guardType(): GuardType
    {
        return GuardType::Admin;
    }
}
