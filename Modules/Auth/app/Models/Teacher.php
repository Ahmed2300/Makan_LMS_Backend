<?php

declare(strict_types=1);

namespace Modules\Auth\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Auth\Models\Concerns\HasMultiGuardIdentity;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\MediaAsset;
use Modules\Teachers\Models\Subject;
use Modules\Teachers\Models\TeacherDocument;
use Modules\Teachers\Models\TeacherPricing;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Teacher extends Authenticatable implements HasMedia
{
    use HasMultiGuardIdentity;
    use InteractsWithMedia;

    protected $table = 'teachers';

    protected $fillable = [
        'teacher_code',
        'agent_id',
        'name',
        'email_normalized',
        'phone_e164',
        'password_hash',
        'specialty',
        'bio',
        'years_of_experience',
        'stages',
        'teaching_languages',
        'instapay_handle',
        'price_per_session',
        'intro_video_asset_id',
        'is_public_visible',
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
            'years_of_experience' => 'integer',
            'stages' => 'array',
            'teaching_languages' => 'array',
            'price_per_session' => 'decimal:2',
            'is_public_visible' => 'boolean',
            'approval_status' => ApprovalStatus::class,
            'account_settings' => 'array',
            'consent_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function guardType(): GuardType
    {
        return GuardType::Teacher;
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TeacherDocument::class, 'teacher_id');
    }

    public function curricula(): BelongsToMany
    {
        return $this->belongsToMany(
            Curriculum::class,
            'teacher_curricula',
            'teacher_id',
            'curriculum_id'
        );
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
        $this->addMediaCollection('cover')->singleFile();
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects', 'teacher_id', 'subject_id');
    }

    public function pricing(): HasMany
    {
        return $this->hasMany(TeacherPricing::class, 'teacher_id');
    }

    public function introVideo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'intro_video_asset_id');
    }

    public function originatedStudents(): HasMany
    {
        return $this->hasMany(Student::class, 'origin_teacher_id');
    }
}
