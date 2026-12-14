<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

interface ApprovalQueueContract
{
    public function enqueue(string $targetType, string $targetId): void;
}
