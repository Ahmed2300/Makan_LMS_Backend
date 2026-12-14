<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

interface PlatformSettingsContract
{
    public function get(string $key, mixed $default = null): mixed;

    public function allPublic(): array;
}
