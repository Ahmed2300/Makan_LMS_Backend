<?php

use Illuminate\Support\Facades\Route;
use Modules\StudentsAndParents\Http\Controllers\AccountDashboardController;
use Modules\StudentsAndParents\Http\Controllers\AgentProfileController;
use Modules\StudentsAndParents\Http\Controllers\ParentLinkController;

Route::prefix('v1')->group(function (): void {
    Route::get('/lookups/curricula', [AccountDashboardController::class, 'curricula']);

    Route::middleware(['auth.multi:agent,teacher,student,parent,admin', 'approved'])->group(function (): void {
        Route::get('/me/dashboard', [AccountDashboardController::class, 'dashboard']);
        Route::put('/me/account-settings', [AccountDashboardController::class, 'updateSettings']);
        Route::put('/me/password', [AccountDashboardController::class, 'updatePassword'])
            ->middleware('throttle:10,1');
    });

    Route::prefix('agent')
        ->middleware(['auth.multi', 'role:agent', 'approved'])
        ->group(function (): void {
            Route::get('/dashboard', [AccountDashboardController::class, 'agentDashboard']);
            Route::post('/profile/avatar', [AgentProfileController::class, 'uploadAvatar']);
            Route::post('/profile/cover', [AgentProfileController::class, 'uploadCover']);
        });

    Route::prefix('teacher')
        ->middleware(['auth.multi', 'role:teacher', 'approved'])
        ->group(function (): void {
            Route::get('/dashboard', [AccountDashboardController::class, 'teacherDashboard']);
        });

    Route::prefix('student')
        ->middleware(['auth.multi', 'role:student'])
        ->group(function (): void {
            Route::get('/dashboard', [AccountDashboardController::class, 'studentDashboard']);
        });

    Route::prefix('parent')
        ->middleware(['auth.multi', 'role:parent'])
        ->group(function (): void {
            Route::get('/dashboard', [AccountDashboardController::class, 'parentDashboard']);
            Route::get('/students', [ParentLinkController::class, 'index']);
            Route::get('/students/{id}', [ParentLinkController::class, 'showChild']);
            Route::delete('/students/{id}', [ParentLinkController::class, 'unlinkChild']);
            Route::post('/students', [ParentLinkController::class, 'storeChild']);
            Route::post('/link-student', [ParentLinkController::class, 'linkStudent']);
            Route::post('/students/{id}/reset-password', [ParentLinkController::class, 'resetChildPassword']);
        });
});
