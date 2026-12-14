<?php

declare(strict_types=1);

namespace Modules\Teachers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Enums\MediaProvider;

class MediaAsset extends Model
{
    use HasUuids;

    protected $table = 'media_assets';

    protected $fillable = [
        'owner_type',
        'owner_id',
        'provider',
        'url_or_key',
    ];

    protected function casts(): array
    {
        return [
            'provider' => MediaProvider::class,
        ];
    }
}
