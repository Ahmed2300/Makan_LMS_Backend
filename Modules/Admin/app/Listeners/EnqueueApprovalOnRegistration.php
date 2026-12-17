<?php

declare(strict_types=1);

namespace Modules\Admin\Listeners;

use Modules\Shared\Contracts\ApprovalQueueContract;
use Modules\Shared\Events\AccountRegistered;

class EnqueueApprovalOnRegistration
{
    public function __construct(
        private readonly ApprovalQueueContract $approvals,
    ) {}

    public function handle(AccountRegistered $event): void
    {
        if (! $event->requiresApproval) {
            return;
        }

        $this->approvals->enqueue($event->guard, $event->userId);
    }
}
