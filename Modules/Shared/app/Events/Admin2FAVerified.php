<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class Admin2FAVerified
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $adminId,
        public readonly ?string $ip = null,
    ) {}
}
