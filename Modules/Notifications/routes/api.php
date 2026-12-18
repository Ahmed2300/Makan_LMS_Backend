<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\InAppNotificationController;
use Modules\Notifications\Http\Controllers\MessagingController;
use Modules\Notifications\Http\Controllers\RealtimePulseController;

Route::prefix('v1')
    ->middleware('auth.multi:agent,teacher,student,parent,admin')
    ->group(function (): void {
        Route::get('/realtime/pulse', [RealtimePulseController::class, 'pulse']);

        Route::prefix('notifications')->group(function (): void {
            Route::get('/', [InAppNotificationController::class, 'index']);
            Route::patch('/{id}/read', [InAppNotificationController::class, 'markRead']);
            Route::post('/read-all', [InAppNotificationController::class, 'markAllRead']);
        });

        Route::prefix('messages')
            ->middleware(['role:parent,teacher', 'approved'])
            ->group(function (): void {
                Route::get('/conversations', [MessagingController::class, 'index']);
                Route::post('/conversations', [MessagingController::class, 'storeConversation']);
                Route::get('/conversations/{id}', [MessagingController::class, 'show']);
                Route::post('/conversations/{id}/messages', [MessagingController::class, 'sendMessage']);
            });
    });
