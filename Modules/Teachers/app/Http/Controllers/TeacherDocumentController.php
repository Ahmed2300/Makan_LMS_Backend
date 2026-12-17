<?php

// Modules/Teachers/Http/Controllers/TeacherDocumentController.php

namespace Modules\Teachers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Teachers\Enums\DocumentType;
use Modules\Teachers\Http\Requests\UploadTeacherDocumentRequest;
use Modules\Teachers\Http\Resources\TeacherDocumentResource;
use Modules\Teachers\Models\TeacherDocument;
use Modules\Teachers\Services\TeacherDocumentService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherDocumentController
{
    public function __construct(
        private readonly TeacherDocumentService $service
    ) {}

    /**
     * GET /api/v1/teacher/documents
     */
    public function index(Request $request): JsonResponse
    {
        $teacherId = $request->user()->id;

        $documents = TeacherDocument::where('teacher_id', $teacherId)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => TeacherDocumentResource::collection($documents),
        ]);
    }

    /**
     * POST /api/v1/teacher/documents
     */
    public function store(UploadTeacherDocumentRequest $request): JsonResponse
    {
        $document = $this->service->upload(
            teacherId: $request->user()->id,
            type: DocumentType::from($request->validated('document_type')),
            file: $request->file('file'),
        );

        return response()->json([
            'message' => 'تم رفع المستند بنجاح.',
            'data' => new TeacherDocumentResource($document),
        ], 201);
    }

    /**
     * DELETE /api/v1/teacher/documents/{id}
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $document = TeacherDocument::findOrFail($id);

        $this->service->delete($document, $request->user()->id);

        return response()->json(['message' => 'تم حذف المستند.']);
    }

    /**
     * GET /api/v1/teacher/documents/{id}/file
     */
    public function file(Request $request, string $id): StreamedResponse
    {
        $document = TeacherDocument::findOrFail($id);

        abort_unless(
            $document->isOwnedBy((string) $request->user()->id),
            403,
            'غير مصرح بالوصول إلى هذا المستند.',
        );

        return $this->service->stream(
            $document,
            $request->boolean('download'),
        );
    }
}
