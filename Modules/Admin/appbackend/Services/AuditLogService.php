<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Modules\Admin\Repositories\Contracts\AuditLogRepositoryInterface;
use Modules\Shared\Contracts\AuditLoggerContract;

class AuditLogService implements AuditLoggerContract
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $logs,
    ) {}

    public function log(
        string $action,
        ?string $actorType = null,
        ?string $actorId = null,
        ?string $targetType = null,
        ?string $targetId = null,
        array $meta = [],
        ?string $ip = null,
    ): void {
        $this->logs->append([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'ip' => $ip ?? request()?->ip(),
            'meta_json' => $meta,
            'created_at' => now(),
        ]);
    }
}
