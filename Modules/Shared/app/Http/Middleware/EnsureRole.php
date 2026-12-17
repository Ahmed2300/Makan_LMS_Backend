<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $userGuard = $request->attributes->get('auth_guard')
            ?? (method_exists($user, 'guardName') ? $user->guardName() : null);

        if (! $userGuard || ($roles !== [] && ! in_array($userGuard, $roles, true))) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'error_code' => 'ROLE_FORBIDDEN',
                'guard' => $userGuard,
            ], 403);
        }

        return $next($request);
    }
}
