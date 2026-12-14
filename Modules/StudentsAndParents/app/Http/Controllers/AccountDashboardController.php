<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\StudentsAndParents\Http\Requests\UpdateAccountSettingsRequest;
use Modules\StudentsAndParents\Services\ParentStudentService;

class AccountDashboardController extends BaseApiController
{
    public function __construct(
        private readonly ParentStudentService $service,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        return $this->ok($this->service->dashboardFor($request->user()));
    }

    public function updateSettings(UpdateAccountSettingsRequest $request): JsonResponse
    {
        $updated = $this->service->updateAccountSettings(
            $request->user(),
            $request->validated('account_settings')
        );

        return $this->ok(['account_settings' => $updated], 'Account settings updated.');
    }

    public function curricula(): JsonResponse
    {
        return $this->ok($this->service->listCurricula());
    }
}
