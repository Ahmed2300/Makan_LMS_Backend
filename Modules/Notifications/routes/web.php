<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationsController;

Route::resource('notifications', NotificationsController::class)->only('index')->names('notifications');
