<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AccountLockoutTriggered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $guard,
        public readonly string $identifier,
        public readonly int $maxAttempts,
        public readonly ?string $ip = null,
    ) {}
}
