<?php

use App\Providers\AppServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Modules\Admin\Providers\AdminServiceProvider;
use Modules\Auth\Providers\AuthServiceProvider;
use Modules\Notifications\Providers\NotificationsServiceProvider;
use Modules\Referrals\Providers\ReferralsServiceProvider;
use Modules\Shared\Providers\SharedServiceProvider;
use Modules\StudentsAndParents\Providers\StudentsAndParentsServiceProvider;
use Modules\Teachers\Providers\TeachersServiceProvider;
return [
    AppServiceProvider::class,
    AdminServiceProvider::class,
    AuthServiceProvider::class,
    NotificationsServiceProvider::class,
    ReferralsServiceProvider::class,
    SharedServiceProvider::class,
    StudentsAndParentsServiceProvider::class,
    TeachersServiceProvider::class
];
