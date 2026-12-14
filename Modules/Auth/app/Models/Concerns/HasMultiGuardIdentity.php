<?php

declare(strict_types=1);

namespace Modules\Auth\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;
use Modules\Shared\Enums\GuardType;

trait HasMultiGuardIdentity
{
    use HasApiTokens;
    use HasUuids;
    use SoftDeletes;

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    abstract public function guardType(): GuardType;

    public function guardName(): string
    {
        return $this->guardType()->value;
    }
}
