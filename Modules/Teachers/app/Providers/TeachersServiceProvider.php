<?php

declare(strict_types=1);

namespace Modules\Teachers\Providers;

use Modules\Teachers\Repositories\Contracts\TeacherRepositoryInterface;
use Modules\Teachers\Repositories\Eloquent\EloquentTeacherRepository;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TeachersServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Teachers';

    protected string $nameLower = 'teachers';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->bind(TeacherRepositoryInterface::class, EloquentTeacherRepository::class);
    }
}
