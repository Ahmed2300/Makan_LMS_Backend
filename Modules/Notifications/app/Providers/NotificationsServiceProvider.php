<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use Modules\Notifications\Services\TransactionalMailer;
use Modules\Shared\Contracts\TransactionalMailerContract;
use Nwidart\Modules\Support\ModuleServiceProvider;

class NotificationsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Notifications';

    protected string $nameLower = 'notifications';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->singleton(TransactionalMailerContract::class, TransactionalMailer::class);
    }
}
