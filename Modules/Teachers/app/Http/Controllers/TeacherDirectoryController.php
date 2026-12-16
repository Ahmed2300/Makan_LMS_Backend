<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Teachers\Http\Resources\TeacherDirectoryResource;
use Modules\Teachers\Services\TeacherProfileService;

class TeacherDirectoryController extends BaseApiController
{
    public function __construct(
        private readonly TeacherProfileService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->listPublicDirectory(
            $request->only(['subject', 'curriculum', 'stage', 'language', 'q', 'sort'])
        );

        return $this->ok([
            'items' => TeacherDirectoryResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $identifier): JsonResponse
    {
        $teacher = $this->service->showPublicTeacher($identifier);
        if (! $teacher) {
            return $this->error('Teacher not found.', 404);
        }

        return $this->ok((new TeacherDirectoryResource($teacher))->resolve($request));
    }

    public function subjects(): JsonResponse
    {
        return $this->ok($this->service->listSubjects());
    }
}
