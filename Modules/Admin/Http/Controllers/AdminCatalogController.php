<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\DTOs\UpsertLookupDto;
use Modules\Admin\Http\Requests\UpsertCurriculumRequest;
use Modules\Admin\Http\Requests\UpsertSubjectRequest;
use Modules\Admin\Repositories\Contracts\AdminLookupRepositoryInterface;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Enums\LinkStatus;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\StudentsAndParents\Models\ParentStudentLink;

class AdminCatalogController extends BaseApiController
{
    public function __construct(
        private readonly AdminLookupRepositoryInterface $lookups,
        private readonly AuditLoggerContract $audit,
    ) {}

    public function subjects(): JsonResponse
    {
        return $this->ok($this->lookups->allSubjects());
    }

    public function storeSubject(UpsertSubjectRequest $request): JsonResponse
    {
        $subject = $this->lookups->createSubject(UpsertLookupDto::fromArray($request->validated()));

        $this->audit->log('admin.subject.created', 'admin', $request->user()->id, 'subject', $subject->id);

        return $this->created($subject, 'Subject created.');
    }

    public function updateSubject(UpsertSubjectRequest $request, string $id): JsonResponse
    {
        $subject = $this->lookups->updateSubject($id, UpsertLookupDto::fromArray($request->validated()));

        $this->audit->log('admin.subject.updated', 'admin', $request->user()->id, 'subject', $subject->id);

        return $this->ok($subject, 'Subject updated.');
    }

    public function destroySubject(Request $request, string $id): JsonResponse
    {
        if (! $this->lookups->deleteSubject($id)) {
            return $this->notFound('Subject not found.');
        }

        $this->audit->log('admin.subject.deleted', 'admin', $request->user()->id, 'subject', $id);

        return $this->ok(null, 'Subject deleted.');
    }

    public function curricula(): JsonResponse
    {
        return $this->ok($this->lookups->allCurricula());
    }

    public function storeCurriculum(UpsertCurriculumRequest $request): JsonResponse
    {
        $curriculum = $this->lookups->createCurriculum(UpsertLookupDto::fromArray($request->validated()));

        $this->audit->log('admin.curriculum.created', 'admin', $request->user()->id, 'curriculum', $curriculum->id);

        return $this->created($curriculum, 'Curriculum created.');
    }

    public function updateCurriculum(UpsertCurriculumRequest $request, string $id): JsonResponse
    {
        $curriculum = $this->lookups->updateCurriculum($id, UpsertLookupDto::fromArray($request->validated()));

        $this->audit->log('admin.curriculum.updated', 'admin', $request->user()->id, 'curriculum', $curriculum->id);

        return $this->ok($curriculum, 'Curriculum updated.');
    }

    public function destroyCurriculum(Request $request, string $id): JsonResponse
    {
        if (! $this->lookups->deleteCurriculum($id)) {
            return $this->notFound('Curriculum not found.');
        }

        $this->audit->log('admin.curriculum.deleted', 'admin', $request->user()->id, 'curriculum', $id);

        return $this->ok(null, 'Curriculum deleted.');
    }

    public function parentLinks(): JsonResponse
    {
        return $this->ok($this->lookups->allParentLinks());
    }

    public function revokeParentLink(Request $request, string $id): JsonResponse
    {
        $link = ParentStudentLink::query()->find($id);
        if (! $link) {
            return $this->notFound('Parent-student link not found.');
        }

        $link->update([
            'status' => LinkStatus::Revoked,
            'revoked_at' => now(),
        ]);

        $this->audit->log('admin.parent_link.revoked', 'admin', $request->user()->id, 'parent_student_link', $link->id);

        return $this->ok($link->fresh(), 'Parent-student link revoked.');
    }

    public function codeSequences(): JsonResponse
    {
        return $this->ok($this->lookups->allCodeSequences());
    }
}
