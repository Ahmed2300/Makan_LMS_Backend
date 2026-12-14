<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AccountModerated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $adminId,
        public readonly string $action,
        public readonly string $guard,
        public readonly string $targetId,
        public readonly array $meta = [],
    ) {}
}
