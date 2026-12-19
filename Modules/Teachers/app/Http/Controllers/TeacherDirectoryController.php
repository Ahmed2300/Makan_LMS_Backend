<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Teachers\Http\Resources\TeacherDirectoryResource;
use Modules\Teachers\Services\DirectoryExclusivityResolver;
use Modules\Teachers\Services\TeacherProfileService;

class TeacherDirectoryController extends BaseApiController
{
    public function __construct(
        private readonly TeacherProfileService $service,
        private readonly DirectoryExclusivityResolver $exclusivity,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $context = $this->exclusivity->resolve($request->user());
        $request->attributes->set('exclusivity_is_scoped_viewer', $context['is_scoped_viewer']);
        $request->attributes->set('exclusivity_own_teacher_ids', $context['own_teacher_ids']);

        $paginator = $this->service->listPublicDirectory(
            $request->only(['subject', 'curriculum', 'stage', 'language', 'q', 'sort']),
            $context
        );

        $response = $this->ok([
            'items' => TeacherDirectoryResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'locked_subject_ids' => $context['locked_subject_ids'],
            ],
        ]);

        return $this->applyCacheHeaders($request, $response);
    }

    public function show(Request $request, string $identifier): JsonResponse
    {
        $context = $this->exclusivity->resolve($request->user());
        $request->attributes->set('exclusivity_is_scoped_viewer', $context['is_scoped_viewer']);
        $request->attributes->set('exclusivity_own_teacher_ids', $context['own_teacher_ids']);

        $teacher = $this->service->showPublicTeacher($identifier, $context);
        if (! $teacher) {
            $hasLocks = $context['locked_subject_ids'] !== [] || $context['locked_specialties'] !== [];
            if ($context['is_scoped_viewer'] && $hasLocks && $this->service->showPublicTeacher($identifier) !== null) {
                $blocked = response()->json([
                    'success' => false,
                    'error_code' => 'SUBJECT_EXCLUSIVE_RESTRICTED',
                    'message' => 'هذا المدرس غير متاح ضمن دليل المواد المرتبطة بحسابك الحالي.',
                ], 403);

                return $this->applyCacheHeaders($request, $blocked);
            }

            return $this->applyCacheHeaders($request, $this->error('Teacher not found.', 404));
        }

        return $this->applyCacheHeaders(
            $request,
            $this->ok((new TeacherDirectoryResource($teacher))->resolve($request))
        );
    }

    public function subjects(): JsonResponse
    {
        return $this->ok($this->service->listSubjects());
    }

    private function applyCacheHeaders(Request $request, JsonResponse $response): JsonResponse
    {
        $response->headers->set('Vary', 'Authorization');
        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
