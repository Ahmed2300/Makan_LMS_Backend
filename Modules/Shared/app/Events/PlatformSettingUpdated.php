<?php

declare(strict_types=1);

namespace Modules\Shared\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PlatformSettingUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $adminId,
        public readonly string $key,
        public readonly mixed $oldValue,
        public readonly mixed $newValue,
    ) {}
}
