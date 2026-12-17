<?php

declare(strict_types=1);

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;

class ApprovalRequest extends Model
{
    use HasUuids;

    protected $table = 'approval_requests';

    protected $fillable = [
        'target_type',
        'target_id',
        'status',
        'reviewed_by',
        'reason',
        'reviewed_at',
    ];

    protected $appends = [
        'target',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function target()
    {
        return match ($this->target_type) {
            GuardType::Agent->value => Agent::query()->find($this->target_id),
            GuardType::Teacher->value => Teacher::query()->find($this->target_id),
            GuardType::Student->value => Student::query()->find($this->target_id),
            GuardType::Parent->value => ParentGuardian::query()->find($this->target_id),
            default => null,
        };
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
