<?php

use Illuminate\Support\Facades\Route;
use Modules\StudentsAndParents\Http\Controllers\AccountDashboardController;
use Modules\StudentsAndParents\Http\Controllers\ParentLinkController;

Route::prefix('v1')->group(function (): void {
    Route::get('/lookups/curricula', [AccountDashboardController::class, 'curricula']);

    Route::middleware('auth.multi:agent,teacher,student,parent,admin')->group(function (): void {
        Route::get('/me/dashboard', [AccountDashboardController::class, 'dashboard']);
        Route::put('/me/account-settings', [AccountDashboardController::class, 'updateSettings']);
    });

    Route::prefix('parent')
        ->middleware('auth.multi:parent')
        ->group(function (): void {
            Route::get('/students', [ParentLinkController::class, 'index']);
            Route::post('/students', [ParentLinkController::class, 'storeChild']);
            Route::post('/link-student', [ParentLinkController::class, 'linkStudent']);
            Route::post('/students/{id}/reset-password', [ParentLinkController::class, 'resetChildPassword']);
        });
});
