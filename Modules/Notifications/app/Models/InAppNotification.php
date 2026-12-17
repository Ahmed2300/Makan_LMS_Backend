<?php

declare(strict_types=1);

namespace Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InAppNotification extends Model
{
    use HasUuids;

    protected $table = 'in_app_notifications';

    protected $fillable = [
        'recipient_guard',
        'recipient_id',
        'category',
        'icon_type',
        'title',
        'body',
        'cta_label',
        'cta_href',
        'meta_json',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'meta_json' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
