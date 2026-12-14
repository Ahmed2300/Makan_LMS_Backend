<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Curriculum extends Model
{
    use HasUuids;

    protected $table = 'curricula';

    protected $fillable = [
        'slug',
        'name_ar',
        'name_en',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
