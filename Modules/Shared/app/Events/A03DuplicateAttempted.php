<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class A03DuplicateAttempted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $attemptedGuard,
        public readonly ?string $emailNormalized,
        public readonly ?string $phoneE164,
        public readonly ?string $ip = null,
    ) {}
}
