<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Auth\Models\Admin;
use Modules\Shared\Enums\ApprovalStatus;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMultiGuard
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = $guards !== [] ? $guards : ['agent', 'teacher', 'student', 'parent', 'admin'];

        if ($bearer = $request->bearerToken()) {
            $token = PersonalAccessToken::findToken($bearer);
            if ($token && $token->tokenable) {
                if ($token->expires_at && $token->expires_at->isPast()) {
                    $token->delete();

                    return response()->json(['success' => false, 'message' => 'Token expired.'], 401);
                }

                $user = $token->tokenable;
                $userGuard = method_exists($user, 'guardName') ? $user->guardName() : null;

                if ($userGuard) {
                    if ($this->isAccountBlocked($user)) {
                        return response()->json(['success' => false, 'message' => 'Account is suspended or deleted.'], 403);
                    }

                    if ($user instanceof Admin) {
                        $idleMinutes = (int) config('makan.tokens.admin_idle_timeout_minutes', 30);
                        if ($token->last_used_at && $token->last_used_at->lt(now()->subMinutes($idleMinutes))) {
                            $token->delete();

                            return response()->json(['success' => false, 'message' => 'Admin session locked due to inactivity.'], 401);
                        }
                    }

                    if (! in_array($userGuard, $guards, true)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'You do not have permission to access this resource.',
                            'error_code' => 'ROLE_FORBIDDEN',
                            'guard' => $userGuard,
                        ], 403);
                    }

                    $token->forceFill(['last_used_at' => now()])->save();
                    Auth::shouldUse($userGuard);
                    $request->setUserResolver(fn () => $user);
                    $request->attributes->set('auth_guard', $userGuard);
                    $request->attributes->set('sanctum_token', $token);

                    return $next($request);
                }
            }
        }

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                $user = Auth::guard($guard)->user();
                if ($this->isAccountBlocked($user)) {
                    Auth::guard($guard)->logout();

                    return response()->json(['success' => false, 'message' => 'Account is suspended or deleted.'], 403);
                }
                Auth::shouldUse($guard);
                $request->setUserResolver(fn () => $user);
                $request->attributes->set('auth_guard', $guard);

                return $next($request);
            }
        }

        return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
    }

    private function isAccountBlocked(mixed $user): bool
    {
        if (method_exists($user, 'trashed') && $user->trashed()) {
            return true;
        }

        if (isset($user->is_active) && $user->is_active === false) {
            return true;
        }

        if (isset($user->approval_status) && $user->approval_status === ApprovalStatus::Suspended) {
            return true;
        }

        return false;
    }
}
