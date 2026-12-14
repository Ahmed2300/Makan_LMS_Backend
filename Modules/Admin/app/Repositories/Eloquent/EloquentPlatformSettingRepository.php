<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Eloquent;

use Illuminate\Support\Collection;
use Modules\Admin\Models\PlatformSetting;
use Modules\Admin\Repositories\Contracts\PlatformSettingRepositoryInterface;

class EloquentPlatformSettingRepository implements PlatformSettingRepositoryInterface
{
    public function findByKey(string $key): ?PlatformSetting
    {
        return PlatformSetting::query()->find($key);
    }

    public function allOrdered(): Collection
    {
        return PlatformSetting::query()->orderBy('category')->orderBy('key')->get();
    }

    public function allPublic(): Collection
    {
        return PlatformSetting::query()->where('is_public', true)->orderBy('key')->get();
    }

    public function upsert(string $key, string $category, array $valueJson, ?string $description, bool $isPublic, ?string $adminId): PlatformSetting
    {
        return PlatformSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'category' => $category,
                'value_json' => $valueJson,
                'description' => $description,
                'is_public' => $isPublic,
                'updated_by' => $adminId,
                'updated_at' => now(),
            ]
        );
    }
}
