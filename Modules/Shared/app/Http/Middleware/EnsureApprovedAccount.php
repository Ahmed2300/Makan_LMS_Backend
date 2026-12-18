<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Shared\Enums\ApprovalStatus;
use Symfony\Component\HttpFoundation\Response;

class EnsureApprovedAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $status = $user->approval_status ?? null;
        if ($status === null) {
            return $next($request);
        }

        $statusValue = $status instanceof ApprovalStatus ? $status->value : (string) $status;
        if ($statusValue !== ApprovalStatus::Active->value) {
            return response()->json([
                'success' => false,
                'message' => 'Account is not active.',
                'error_code' => 'ACCOUNT_NOT_ACTIVE',
                'approval_status' => $statusValue,
            ], 403);
        }

        return $next($request);
    }
}
