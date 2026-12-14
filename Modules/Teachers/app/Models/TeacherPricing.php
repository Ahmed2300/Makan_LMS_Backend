<?php

declare(strict_types=1);

namespace Modules\Teachers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Auth\Models\Teacher;

class TeacherPricing extends Model
{
    use HasUuids;

    protected $table = 'teacher_pricing';

    protected $fillable = [
        'teacher_id',
        'currency',
        'price_per_session',
    ];

    protected function casts(): array
    {
        return [
            'price_per_session' => 'decimal:2',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }
}
