<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Eloquent;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Admin\Models\AuditLog;
use Modules\Admin\Repositories\Contracts\AuditLogRepositoryInterface;

class EloquentAuditLogRepository implements AuditLogRepositoryInterface
{
    public function append(array $data): AuditLog
    {
        return AuditLog::query()->create($data);
    }

    public function paginateLatest(int $perPage = 25): LengthAwarePaginator
    {
        return AuditLog::query()->orderByDesc('created_at')->paginate($perPage);
    }
}
