<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Modules\Admin\Repositories\Contracts\ApprovalRepositoryInterface;
use Modules\Shared\Contracts\ApprovalQueueContract;

class ApprovalQueueService implements ApprovalQueueContract
{
    public function __construct(
        private readonly ApprovalRepositoryInterface $approvals,
    ) {}

    public function enqueue(string $targetType, string $targetId): void
    {
        $this->approvals->createPending($targetType, $targetId);
    }
}
