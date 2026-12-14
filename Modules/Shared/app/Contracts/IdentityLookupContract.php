<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Shared\Enums\GuardType;

interface IdentityLookupContract
{
    public function existsEmailOrPhoneAnywhere(
        ?string $emailNormalized,
        ?string $phoneE164,
        ?GuardType $ignoreGuard = null,
        ?string $ignoreId = null,
    ): bool;

    public function findByGuardAndId(GuardType $guard, string $id): ?Authenticatable;
}
