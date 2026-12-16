<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\MultiGuardAuthController;

Route::prefix('v1/auth')->group(function (): void {
    Route::middleware('captcha.turnstile')->group(function (): void {
        Route::post('/register/agent', [MultiGuardAuthController::class, 'registerAgent']);
        Route::post('/register/teacher', [MultiGuardAuthController::class, 'registerTeacher']);
        Route::post('/register/student', [MultiGuardAuthController::class, 'registerStudent']);
        Route::post('/register/parent', [MultiGuardAuthController::class, 'registerParent']);
    });

    Route::post('/login', [MultiGuardAuthController::class, 'login']);
    Route::post('/login/student-code', [MultiGuardAuthController::class, 'loginStudentCode']);
    Route::post('/admin/login', [MultiGuardAuthController::class, 'adminLogin']);
    Route::post('/refresh', [MultiGuardAuthController::class, 'refresh']);

    Route::middleware('auth.multi:admin')->group(function (): void {
        Route::post('/admin/2fa/verify', [MultiGuardAuthController::class, 'verifyAdmin2fa']);
    });

    Route::middleware('auth.multi:agent,teacher,student,parent,admin')->group(function (): void {
        Route::get('/me', [MultiGuardAuthController::class, 'me']);
        Route::post('/logout', [MultiGuardAuthController::class, 'logout']);
    });
});
