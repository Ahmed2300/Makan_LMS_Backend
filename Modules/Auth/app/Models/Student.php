<?php

declare(strict_types=1);

namespace Modules\Auth\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Auth\Models\Concerns\HasMultiGuardIdentity;
use Modules\Shared\Enums\GuardType;
use Modules\StudentsAndParents\Models\Curriculum;

class Student extends Authenticatable
{
    use HasMultiGuardIdentity;

    protected $table = 'students';

    protected $fillable = [
        'student_code',
        'origin_teacher_id',
        'curriculum_id',
        'name',
        'grade_level',
        'birth_date',
        'email_normalized',
        'phone_e164',
        'password_hash',
        'must_change_password',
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
            'birth_date' => 'date',
            'must_change_password' => 'boolean',
            'account_settings' => 'array',
            'consent_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function guardType(): GuardType
    {
        return GuardType::Student;
    }

    public function originTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'origin_teacher_id');
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(ParentGuardian::class, 'parent_student_links', 'student_id', 'parent_id')
            ->withPivot(['status', 'linked_at', 'revoked_at'])
            ->withTimestamps();
    }
}
