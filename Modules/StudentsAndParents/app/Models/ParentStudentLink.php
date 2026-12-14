<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Enums\LinkStatus;

class ParentStudentLink extends Model
{
    use HasUuids;

    protected $table = 'parent_student_links';

    protected $fillable = [
        'parent_id',
        'student_id',
        'status',
        'linked_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => LinkStatus::class,
            'linked_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
