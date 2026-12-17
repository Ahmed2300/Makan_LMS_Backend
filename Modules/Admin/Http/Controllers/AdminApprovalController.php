<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\Http\Requests\ApproveAgentRequest;
use Modules\Admin\Http\Requests\RejectAccountRequest;
use Modules\Admin\Http\Requests\ToggleTeacherVisibilityRequest;
use Modules\Admin\Http\Resources\ApprovalRequestResource;
use Modules\Admin\Services\AdminApprovalService;
use Modules\Shared\Enums\PayoutMode;
use Modules\Shared\Http\Controllers\BaseApiController;

class AdminApprovalController extends BaseApiController
{
    public function __construct(
        private readonly AdminApprovalService $approvals,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->approvals->listPending($request->query('type'));

        return $this->paginated(
            $paginator,
            ApprovalRequestResource::collection($paginator->items())->resolve($request)
        );
    }

    public function approveAgent(ApproveAgentRequest $request, string $id): JsonResponse
    {
        $agent = $this->approvals->approveAgent(
            $request->user(),
            $id,
            PayoutMode::from($request->validated('payout_mode'))
        );

        return $this->ok($agent, 'Agent approved and activated.');
    }

    public function rejectAgent(RejectAccountRequest $request, string $id): JsonResponse
    {
        $agent = $this->approvals->rejectAgent($request->user(), $id, $request->validated('reason'));

        return $this->ok($agent, 'Agent application rejected.');
    }

    public function approveTeacher(Request $request, string $id): JsonResponse
    {
        $teacher = $this->approvals->approveTeacher($request->user(), $id);

        return $this->ok($teacher, 'Teacher approved and published to directory.');
    }

    public function rejectTeacher(RejectAccountRequest $request, string $id): JsonResponse
    {
        $teacher = $this->approvals->rejectTeacher($request->user(), $id, $request->validated('reason'));

        return $this->ok($teacher, 'Teacher application rejected.');
    }

    public function setTeacherVisibility(ToggleTeacherVisibilityRequest $request, string $id): JsonResponse
    {
        $teacher = $this->approvals->setTeacherVisibility(
            $request->user(),
            $id,
            (bool) $request->validated('is_public_visible')
        );

        return $this->ok($teacher, 'Teacher visibility updated.');
    }
}
