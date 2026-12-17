<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Eloquent;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Admin\Models\ApprovalRequest;
use Modules\Admin\Repositories\Contracts\ApprovalRepositoryInterface;
use Modules\Shared\Enums\ApprovalStatus;

class EloquentApprovalRepository implements ApprovalRepositoryInterface
{
    public function createPending(string $targetType, string $targetId): ApprovalRequest
    {
        return ApprovalRequest::query()->create([
            'target_type' => $targetType,
            'target_id' => $targetId,
            'status' => ApprovalStatus::PendingApproval,
        ]);
    }

    public function findLatestForTarget(string $targetType, string $targetId): ?ApprovalRequest
    {
        return ApprovalRequest::query()
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->latest('created_at')
            ->first();
    }

    public function paginatePending(?string $targetType = null, int $perPage = 20): LengthAwarePaginator
    {
        return ApprovalRequest::query()
            ->when($targetType, fn ($query) => $query->where('target_type', $targetType))
            ->where('status', ApprovalStatus::PendingApproval->value)
            ->orderBy('created_at')
            ->paginate($perPage);
    }
}
