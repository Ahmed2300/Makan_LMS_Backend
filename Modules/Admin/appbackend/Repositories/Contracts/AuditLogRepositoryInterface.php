<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Admin\Models\AuditLog;

interface AuditLogRepositoryInterface
{
    public function append(array $data): AuditLog;

    public function paginateLatest(int $perPage = 25): LengthAwarePaginator;
}
