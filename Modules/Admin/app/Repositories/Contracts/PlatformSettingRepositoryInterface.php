<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Admin\Models\PlatformSetting;

interface PlatformSettingRepositoryInterface
{
    public function findByKey(string $key): ?PlatformSetting;

    public function allOrdered(): Collection;

    public function allPublic(): Collection;

    public function upsert(string $key, string $category, array $valueJson, ?string $description, bool $isPublic, ?string $adminId): PlatformSetting;
}
