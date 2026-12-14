<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Providers;

use Modules\StudentsAndParents\Repositories\Contracts\ParentLinkRepositoryInterface;
use Modules\StudentsAndParents\Repositories\Eloquent\EloquentParentLinkRepository;
use Nwidart\Modules\Support\ModuleServiceProvider;

class StudentsAndParentsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'StudentsAndParents';

    protected string $nameLower = 'studentsandparents';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->bind(ParentLinkRepositoryInterface::class, EloquentParentLinkRepository::class);
    }
}
