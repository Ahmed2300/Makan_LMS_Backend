<?php

declare(strict_types=1);

namespace Modules\Referrals\Providers;

use Modules\Referrals\Repositories\Contracts\CodeSequenceRepositoryInterface;
use Modules\Referrals\Repositories\Eloquent\EloquentCodeSequenceRepository;
use Modules\Referrals\Services\CodeSequenceService;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReferralsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Referrals';

    protected string $nameLower = 'referrals';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->bind(CodeSequenceRepositoryInterface::class, EloquentCodeSequenceRepository::class);
        $this->app->singleton(CodeGeneratorContract::class, CodeSequenceService::class);
    }
}
