<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Http\Controllers\SharedController;

Route::resource('shareds', SharedController::class)->only('index')->names('shared');
