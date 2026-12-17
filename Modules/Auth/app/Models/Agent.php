<?php

declare(strict_types=1);

namespace Modules\Auth\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Auth\Models\Concerns\HasMultiGuardIdentity;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Enums\PayoutMode;

class Agent extends Authenticatable
{
    use HasMultiGuardIdentity;

    protected $table = 'agents';

    protected $fillable = [
        'agent_code',
        'name',
        'email_normalized',
        'phone_e164',
        'password_hash',
        'payout_mode',
        'referral_slug',
        'expected_teachers_count',
        'approval_status',
        'account_settings',
        'avatar_url',
        'cover_url',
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
            'payout_mode' => PayoutMode::class,
            'approval_status' => ApprovalStatus::class,
            'expected_teachers_count' => 'integer',
            'account_settings' => 'array',
            'consent_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function guardType(): GuardType
    {
        return GuardType::Agent;
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class, 'agent_id');
    }
}
