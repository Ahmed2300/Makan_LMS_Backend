<?php

use Illuminate\Support\Facades\Route;
use Modules\Referrals\Http\Controllers\ReferralsController;

Route::resource('referrals', ReferralsController::class)->only('index')->names('referrals');
