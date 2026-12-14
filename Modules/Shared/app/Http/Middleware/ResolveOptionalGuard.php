<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class ResolveOptionalGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($bearer = $request->bearerToken()) {
            $token = PersonalAccessToken::findToken($bearer);
            if ($token && $token->tokenable && (! $token->expires_at || $token->expires_at->isFuture())) {
                $user = $token->tokenable;
                $guard = method_exists($user, 'guardName') ? $user->guardName() : null;
                if ($guard) {
                    Auth::shouldUse($guard);
                    $request->setUserResolver(fn () => $user);
                    $request->attributes->set('auth_guard', $guard);
                }
            }
        }

        return $next($request);
    }
}
