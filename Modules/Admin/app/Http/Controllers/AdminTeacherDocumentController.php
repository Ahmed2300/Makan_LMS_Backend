<?php

// Modules/Admin/Http/Controllers/AdminTeacherDocumentController.php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Teachers\Enums\DocumentStatus;
use Modules\Teachers\Http\Requests\ReviewTeacherDocumentRequest;
use Modules\Teachers\Http\Resources\TeacherDocumentResource;
use Modules\Teachers\Models\TeacherDocument;
use Modules\Teachers\Services\TeacherDocumentService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminTeacherDocumentController
{
    public function __construct(
        private readonly TeacherDocumentService $service,
        private readonly AuditLoggerContract $audit,
    ) {}

    /**
     * GET /api/v1/admin/teachers/{id}/documents/{docId}/file
     */
    public function file(string $id, string $docId): StreamedResponse
    {
        $document = TeacherDocument::where('teacher_id', $id)->findOrFail($docId);

        return $this->service->stream($document);
    }

    /**
     * PATCH /api/v1/admin/teachers/{id}/documents/{docId}
     */
    public function review(ReviewTeacherDocumentRequest $request, string $id, string $docId): JsonResponse
    {
        $document = TeacherDocument::where('teacher_id', $id)->findOrFail($docId);

        $updated = $this->service->review(
            document: $document,
            adminId: (string) $request->user()->id,
            status: DocumentStatus::from($request->validated('status')),
            reason: $request->validated('rejection_reason'),
        );

        $this->audit->log(
            action: 'teacher_document.'.$updated->status->value,
            actorType: 'admin',
            actorId: (string) $request->user()->id,
            targetType: 'teacher_document',
            targetId: (string) $updated->id,
            meta: [
                'teacher_id' => $updated->teacher_id,
                'document_type' => $updated->document_type->value,
                'rejection_reason' => $updated->rejection_reason,
            ],
        );

        return response()->json([
            'message' => $updated->status === DocumentStatus::Approved
                ? 'تمت الموافقة على المستند.'
                : 'تم رفض المستند.',
            'data' => new TeacherDocumentResource($updated),
        ]);
    }
}
