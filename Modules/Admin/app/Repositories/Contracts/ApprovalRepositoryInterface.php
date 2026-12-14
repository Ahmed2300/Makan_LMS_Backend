<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Admin\Models\ApprovalRequest;

interface ApprovalRepositoryInterface
{
    public function createPending(string $targetType, string $targetId): ApprovalRequest;

    public function findLatestForTarget(string $targetType, string $targetId): ?ApprovalRequest;

    public function paginatePending(?string $targetType = null, int $perPage = 20): LengthAwarePaginator;
}
