<?php

declare(strict_types=1);

namespace Modules\Teachers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TeacherSubject extends Model
{
    use HasUuids;

    protected $table = 'teacher_subjects';

    public $timestamps = false;

    protected $fillable = [
        'teacher_id',
        'subject_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
