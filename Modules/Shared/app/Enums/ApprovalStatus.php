<?php

declare(strict_types=1);

namespace Modules\Shared\Enums;

enum ApprovalStatus: string
{
    case PendingApproval = 'PENDING_APPROVAL';
    case Active = 'ACTIVE';
    case Rejected = 'REJECTED';
    case Suspended = 'SUSPENDED';
}
