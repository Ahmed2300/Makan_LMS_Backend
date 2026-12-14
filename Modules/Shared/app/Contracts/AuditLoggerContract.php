<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

interface AuditLoggerContract
{
    public function log(
        string $action,
        ?string $actorType = null,
        ?string $actorId = null,
        ?string $targetType = null,
        ?string $targetId = null,
        array $meta = [],
        ?string $ip = null,
    ): void;
}
