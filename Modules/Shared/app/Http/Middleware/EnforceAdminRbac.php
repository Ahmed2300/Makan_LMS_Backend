<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Auth\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

class EnforceAdminRbac
{
    public function handle(Request $request, Closure $next, string ...$permissionsOrRoles): Response
    {
        $admin = $request->user();
        if (! $admin instanceof Admin || ! $admin->is_active) {
            return response()->json(['success' => false, 'message' => 'Forbidden.'], 403);
        }

        if ($admin->rbac_role === 'super_admin' || $admin->hasRole('super_admin')) {
            return $next($request);
        }

        if ($permissionsOrRoles === []) {
            return $next($request);
        }

        foreach ($permissionsOrRoles as $check) {
            if ($admin->hasRole($check) || $admin->hasPermissionTo($check, 'admin')) {
                return $next($request);
            }
        }

        return response()->json(['success' => false, 'message' => 'Insufficient admin role or permission.'], 403);
    }
}
