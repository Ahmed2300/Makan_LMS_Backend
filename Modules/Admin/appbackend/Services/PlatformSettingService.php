<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\Cache;
use Modules\Admin\Repositories\Contracts\PlatformSettingRepositoryInterface;
use Modules\Shared\Contracts\PlatformSettingsContract;

class PlatformSettingService implements PlatformSettingsContract
{
    public const PUBLIC_CACHE_KEY = 'platform_settings:public';

    public function __construct(
        private readonly PlatformSettingRepositoryInterface $settings,
    ) {}

    public static function keyCacheKey(string $key): string
    {
        return "platform_settings:key:{$key}";
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $cached = Cache::remember(self::keyCacheKey($key), 3600, function () use ($key) {
            $row = $this->settings->findByKey($key);

            return $row ? ['found' => true, 'value' => $row->value_json] : ['found' => false];
        });

        return $cached['found'] ? $cached['value'] : $default;
    }

    public function allPublic(): array
    {
        return Cache::remember(self::PUBLIC_CACHE_KEY, 3600, function () {
            return $this->settings->allPublic()
                ->mapWithKeys(fn ($row) => [$row->key => $row->value_json])
                ->all();
        });
    }
}
