<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Notifications\Listeners\SendTransactionalEmailOnEvent;

class EventServiceProvider extends ServiceProvider
{
    protected $subscribe = [
        SendTransactionalEmailOnEvent::class,
    ];
}
