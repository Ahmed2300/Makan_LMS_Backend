<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;

Route::resource('auths', AuthController::class)->only('index')->names('auth');
