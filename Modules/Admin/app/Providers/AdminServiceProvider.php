<?php

declare(strict_types=1);

namespace Modules\Admin\Providers;

use Modules\Admin\Repositories\Contracts\AdminLookupRepositoryInterface;
use Modules\Admin\Repositories\Contracts\ApprovalRepositoryInterface;
use Modules\Admin\Repositories\Contracts\AuditLogRepositoryInterface;
use Modules\Admin\Repositories\Contracts\PlatformSettingRepositoryInterface;
use Modules\Admin\Repositories\Eloquent\EloquentAdminLookupRepository;
use Modules\Admin\Repositories\Eloquent\EloquentApprovalRepository;
use Modules\Admin\Repositories\Eloquent\EloquentAuditLogRepository;
use Modules\Admin\Repositories\Eloquent\EloquentPlatformSettingRepository;
use Modules\Admin\Services\ApprovalQueueService;
use Modules\Admin\Services\AuditLogService;
use Modules\Admin\Services\PlatformSettingService;
use Modules\Shared\Contracts\ApprovalQueueContract;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Contracts\PlatformSettingsContract;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AdminServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Admin';

    protected string $nameLower = 'admin';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(ApprovalRepositoryInterface::class, EloquentApprovalRepository::class);
        $this->app->bind(PlatformSettingRepositoryInterface::class, EloquentPlatformSettingRepository::class);
        $this->app->bind(AuditLogRepositoryInterface::class, EloquentAuditLogRepository::class);
        $this->app->bind(AdminLookupRepositoryInterface::class, EloquentAdminLookupRepository::class);

        $this->app->singleton(AuditLoggerContract::class, AuditLogService::class);
        $this->app->singleton(PlatformSettingsContract::class, PlatformSettingService::class);
        $this->app->singleton(ApprovalQueueContract::class, ApprovalQueueService::class);
    }
}
