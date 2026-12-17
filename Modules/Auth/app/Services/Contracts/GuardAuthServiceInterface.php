<?php

declare(strict_types=1);

namespace Modules\Auth\Services\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Shared\Enums\GuardType;

interface GuardAuthServiceInterface
{
    public function guardType(): GuardType;

    public function register(array $data, ?string $ip = null): array;

    public function login(string $identifier, string $password, ?string $ip = null, string $entryPoint = 'unified'): array;

    public function logout(Authenticatable $user, ?PersonalAccessToken $currentToken = null, ?string $plainRefreshToken = null): string;
}
