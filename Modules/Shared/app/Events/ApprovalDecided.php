<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ApprovalDecided
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $adminId,
        public readonly string $targetType,
        public readonly string $targetId,
        public readonly bool $approved,
        public readonly string $email,
        public readonly string $name,
        public readonly ?string $displayCode = null,
        public readonly ?string $referralUrl = null,
        public readonly ?string $reason = null,
        public readonly array $meta = [],
    ) {}
}
