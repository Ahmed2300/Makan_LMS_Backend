<?php

declare(strict_types=1);

namespace Modules\Auth\Repositories\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Shared\Contracts\IdentityLookupContract;
use Modules\Shared\Enums\GuardType;

interface GuardIdentityRepositoryInterface extends IdentityLookupContract
{
    public function findByIdentifier(GuardType $guard, string $identifier): ?Authenticatable;
}
