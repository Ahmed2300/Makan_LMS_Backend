<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Http\Resources\AuditLogResource;
use Modules\Admin\Services\AdminDashboardService;
use Modules\Shared\Http\Controllers\BaseApiController;

class AdminDashboardController extends BaseApiController
{
    public function __construct(
        private readonly AdminDashboardService $dashboard,
    ) {}

    public function stats(): JsonResponse
    {
        return $this->ok($this->dashboard->stats());
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $paginator = $this->dashboard->auditLogs();

        return $this->paginated(
            $paginator,
            AuditLogResource::collection($paginator->items())->resolve($request)
        );
    }
}
