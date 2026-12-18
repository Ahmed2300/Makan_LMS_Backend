<?php

use Illuminate\Support\Facades\Route;
use Modules\Teachers\Http\Controllers\TeacherDirectoryController;
use Modules\Teachers\Http\Controllers\TeacherDocumentController;
use Modules\Teachers\Http\Controllers\TeacherProfileController;

Route::prefix('v1')->group(function (): void {
    Route::middleware('auth.optional')->group(function (): void {
        Route::get('/directory/teachers', [TeacherDirectoryController::class, 'index']);
        Route::get('/directory/teachers/{identifier}', [TeacherDirectoryController::class, 'show']);
        Route::get('/lookups/subjects', [TeacherDirectoryController::class, 'subjects']);
    });

    Route::prefix('teacher')
        ->middleware(['auth.multi:teacher', 'role:teacher', 'approved'])
        ->group(function (): void {
            Route::get('/profile', [TeacherProfileController::class, 'show']);
            Route::put('/profile', [TeacherProfileController::class, 'update']);
            Route::post('/profile/avatar', [TeacherProfileController::class, 'uploadAvatar']);
            Route::post('/profile/cover', [TeacherProfileController::class, 'uploadCover']);
            Route::post('/pricing', [TeacherProfileController::class, 'storePricing']);
            Route::delete('/pricing/{id}', [TeacherProfileController::class, 'destroyPricing']);

            Route::get('/documents', [TeacherDocumentController::class, 'index']);
            Route::post('/documents', [TeacherDocumentController::class, 'store']);
            Route::delete('/documents/{id}', [TeacherDocumentController::class, 'destroy']);
            Route::get('/documents/{id}/file', [TeacherDocumentController::class, 'file']);
        });
});
