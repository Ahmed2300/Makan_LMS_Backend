<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AccountRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $guard,
        public readonly string $userId,
        public readonly ?string $email,
        public readonly string $name,
        public readonly string $roleLabelAr,
        public readonly bool $requiresApproval = false,
        public readonly array $meta = [],
        public readonly ?string $ip = null,
    ) {}
}
