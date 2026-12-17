<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Admin\DTOs\UpdateSettingDto;
use Modules\Admin\Models\PlatformSetting;
use Modules\Admin\Repositories\Contracts\PlatformSettingRepositoryInterface;
use Modules\Auth\Models\Admin;
use Modules\Shared\Events\PlatformSettingUpdated;

class AdminSettingManagementService
{
    public function __construct(
        private readonly PlatformSettingRepositoryInterface $settings,
    ) {}

    public function listAll(): Collection
    {
        return $this->settings->allOrdered();
    }

    public function update(Admin $admin, UpdateSettingDto $dto): PlatformSetting
    {
        $existing = $this->settings->findByKey($dto->key);
        $oldValue = $existing?->value_json;

        $updated = $this->settings->upsert(
            $dto->key,
            $dto->category,
            $dto->valueJson,
            $dto->description,
            $dto->isPublic,
            $admin->id
        );

        Cache::forget(PlatformSettingService::keyCacheKey($dto->key));
        Cache::forget(PlatformSettingService::PUBLIC_CACHE_KEY);

        event(new PlatformSettingUpdated($admin->id, $dto->key, $oldValue, $dto->valueJson));

        return $updated;
    }
}
