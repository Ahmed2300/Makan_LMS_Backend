<?php

declare(strict_types=1);

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Auth\Models\Admin;
use Modules\Shared\Enums\ApprovalStatus;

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

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
