<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Modules\Shared\Http\Middleware\AuthenticateMultiGuard;
use Modules\Shared\Http\Middleware\EnforceAdminRbac;
use Modules\Shared\Http\Middleware\EnsureAdmin2FA;
use Modules\Shared\Http\Middleware\EnsureApprovedAccount;
use Modules\Shared\Http\Middleware\EnsureRole;
use Modules\Shared\Http\Middleware\ResolveOptionalGuard;
use Modules\Shared\Http\Middleware\VerifyTurnstileCaptcha;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias([
            'captcha.turnstile' => VerifyTurnstileCaptcha::class,
            'auth.multi' => AuthenticateMultiGuard::class,
            'auth.optional' => ResolveOptionalGuard::class,
            'role' => EnsureRole::class,
            'approved' => EnsureApprovedAccount::class,
            'admin.2fa' => EnsureAdmin2FA::class,
            'admin.rbac' => EnforceAdminRbac::class,
        ]);
        $middleware->preventRequestForgery(except: [
            'api/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);
    })->create();
