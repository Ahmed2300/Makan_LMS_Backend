<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Auth\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin2FA
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof Admin) {
            return response()->json(['success' => false, 'message' => 'Admin authentication required.'], 403);
        }

        /** @var PersonalAccessToken|null $token */
        $token = $request->attributes->get('sanctum_token');
        if ($token) {
            if (! $token->can('admin:2fa_verified')) {
                return response()->json(['success' => false, 'message' => 'Two-factor authentication verification required.'], 403);
            }

            return $next($request);
        }

        if ($request->hasSession() && $request->session()->get('admin_2fa_verified') === true) {
            return $next($request);
        }

        return response()->json(['success' => false, 'message' => 'Two-factor authentication verification required.'], 403);
    }
}
