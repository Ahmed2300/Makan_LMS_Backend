<?php

declare(strict_types=1);

namespace Modules\Admin\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Admin\Listeners\EnqueueApprovalOnRegistration;
use Modules\Admin\Listeners\WriteAuditLogOnSystemEvent;
use Modules\Shared\Events\AccountRegistered;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        AccountRegistered::class => [
            EnqueueApprovalOnRegistration::class,
        ],
    ];

    protected $subscribe = [
        WriteAuditLogOnSystemEvent::class,
    ];
}
