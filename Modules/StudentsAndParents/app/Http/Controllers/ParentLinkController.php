<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\StudentsAndParents\Http\Requests\CreateChildStudentRequest;
use Modules\StudentsAndParents\Http\Requests\LinkStudentRequest;
use Modules\StudentsAndParents\Http\Requests\ResetChildPasswordRequest;
use Modules\StudentsAndParents\Services\ParentStudentService;

class ParentLinkController extends BaseApiController
{
    public function __construct(
        private readonly ParentStudentService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->service->listLinkedChildren($request->user()));
    }

    public function showChild(Request $request, string $id): JsonResponse
    {
        $child = $this->service->getLinkedChildDetails($request->user(), $id);
        if (! $child) {
            return $this->error('Linked student not found.', 404);
        }

        return $this->ok($child);
    }

    public function unlinkChild(Request $request, string $id): JsonResponse
    {
        $unlinked = $this->service->unlinkChild($request->user(), $id);
        if (! $unlinked) {
            return $this->error('Linked student not found.', 404);
        }

        return $this->ok(['unlinked' => true], 'Student unlinked from parent account.');
    }

    public function storeChild(CreateChildStudentRequest $request): JsonResponse
    {
        $result = $this->service->createChildStudent(
            $request->user(),
            $request->validated(),
            $request->ip()
        );

        return $this->created($result, 'Child student created and linked to parent account.');
    }

    public function linkStudent(LinkStudentRequest $request): JsonResponse
    {
        $link = $this->service->linkByStudentCode(
            $request->user(),
            $request->validated('student_code')
        );

        if (! $link) {
            return $this->error('Student code not found.', 404);
        }

        return $this->created($link, 'Student linked to parent account.');
    }

    public function resetChildPassword(ResetChildPasswordRequest $request, string $id): JsonResponse
    {
        $student = $this->service->resetChildPassword(
            $request->user(),
            $id,
            $request->validated('new_password')
        );

        if (! $student) {
            return $this->error('Linked student not found.', 404);
        }

        return $this->ok([
            'student_id' => $student->id,
            'must_change_password' => $student->must_change_password,
        ], 'Student password reset and active sessions revoked.');
    }
}
