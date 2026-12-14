<?php

declare(strict_types=1);

namespace Modules\Referrals\Models;

use Illuminate\Database\Eloquent\Model;

class CodeSequence extends Model
{
    protected $table = 'code_sequences';

    protected $primaryKey = 'scope_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'scope_key',
        'prefix',
        'last_value',
        'min_padding',
    ];

    protected function casts(): array
    {
        return [
            'last_value' => 'integer',
            'min_padding' => 'integer',
        ];
    }
}
