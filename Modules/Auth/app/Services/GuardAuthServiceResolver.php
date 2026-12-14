<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Modules\Auth\Services\Contracts\GuardAuthServiceInterface;
use Modules\Shared\Enums\GuardType;

class GuardAuthServiceResolver
{
    public function for(GuardType $guard): GuardAuthServiceInterface
    {
        return match ($guard) {
            GuardType::Agent => app(AgentAuthService::class),
            GuardType::Teacher => app(TeacherAuthService::class),
            GuardType::Student => app(StudentAuthService::class),
            GuardType::Parent => app(ParentAuthService::class),
            GuardType::Admin => app(AdminAuthService::class),
        };
    }
}
