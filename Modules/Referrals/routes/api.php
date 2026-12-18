<?php

use Illuminate\Support\Facades\Route;
use Modules\Referrals\Http\Controllers\ReferralController;

Route::prefix('v1')->group(function (): void {
    Route::get('/referrals/validate/{code}', [ReferralController::class, 'validateCode']);

    Route::middleware(['auth.multi:agent,teacher', 'approved'])->group(function (): void {
        Route::get('/me/referral-info', [ReferralController::class, 'me']);
    });
});
