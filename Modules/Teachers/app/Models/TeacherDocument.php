<?php

// Modules/Teachers/Models/TeacherDocument.php

namespace Modules\Teachers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Teacher;
use Modules\Teachers\Enums\DocumentStatus;
use Modules\Teachers\Enums\DocumentType;

class TeacherDocument extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'teacher_id',
        'document_type',
        'original_name',
        'mime_type',
        'size_bytes',
        'disk_path',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'document_type' => DocumentType::class,
        'status' => DocumentStatus::class,
        'size_bytes' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    // علاقات
    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    // Scopes
    public function scopePending($q)
    {
        return $q->where('status', DocumentStatus::Pending);
    }

    public function scopeApproved($q)
    {
        return $q->where('status', DocumentStatus::Approved);
    }

    public function scopeRejected($q)
    {
        return $q->where('status', DocumentStatus::Rejected);
    }

    // Helpers
    public function isOwnedBy(string $teacherId): bool
    {
        return $this->teacher_id === $teacherId;
    }

    public function isPending(): bool
    {
        return $this->status === DocumentStatus::Pending;
    }
}
