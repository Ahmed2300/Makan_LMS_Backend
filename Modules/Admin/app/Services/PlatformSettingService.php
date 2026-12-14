<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Modules\Admin\Repositories\Contracts\PlatformSettingRepositoryInterface;
use Modules\Shared\Contracts\PlatformSettingsContract;

class PlatformSettingService implements PlatformSettingsContract
{
    public function __construct(
        private readonly PlatformSettingRepositoryInterface $settings,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->settings->findByKey($key);

        return $row ? $row->value_json : $default;
    }

    public function allPublic(): array
    {
        return $this->settings->allPublic()
            ->mapWithKeys(fn ($row) => [$row->key => $row->value_json])
            ->all();
    }
}
