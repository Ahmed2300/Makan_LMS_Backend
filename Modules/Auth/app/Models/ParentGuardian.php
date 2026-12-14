<?php

declare(strict_types=1);

namespace Modules\Auth\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Auth\Models\Concerns\HasMultiGuardIdentity;
use Modules\Shared\Enums\GuardType;

class ParentGuardian extends Authenticatable
{
    use HasMultiGuardIdentity;

    protected $table = 'parents';

    protected $fillable = [
        'parent_code',
        'name',
        'email_normalized',
        'phone_e164',
        'password_hash',
        'preferred_channel',
        'account_settings',
        'consent_at',
        'deleted_by',
        'delete_reason',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'account_settings' => 'array',
            'consent_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function guardType(): GuardType
    {
        return GuardType::Parent;
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'parent_student_links', 'parent_id', 'student_id')
            ->withPivot(['status', 'linked_at', 'revoked_at'])
            ->withTimestamps();
    }
}
