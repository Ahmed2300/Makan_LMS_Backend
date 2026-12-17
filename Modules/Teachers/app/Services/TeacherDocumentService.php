<?php

// Modules/Teachers/Services/TeacherDocumentService.php

namespace Modules\Teachers\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Teachers\Enums\DocumentStatus;
use Modules\Teachers\Enums\DocumentType;
use Modules\Teachers\Models\TeacherDocument;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherDocumentService
{
    private const DISK = 'local';

    private const BASE_PATH = 'teacher-documents';

    /**
     * رفع مستند جديد
     */
    public function upload(string $teacherId, DocumentType $type, UploadedFile $file): TeacherDocument
    {
        $realMime = (string) ($file->getMimeType() ?: '');
        $allowedMimeTypes = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        abort_unless(isset($allowedMimeTypes[$realMime]), 422, 'نوع الملف الحقيقي غير مسموح به.');

        $extension = $allowedMimeTypes[$realMime];
        $path = self::BASE_PATH.'/'.$teacherId.'/'.Str::uuid().'.'.$extension;

        $stored = Storage::disk(self::DISK)->putFileAs(
            dirname($path),
            $file,
            basename($path),
        );

        abort_unless($stored !== false, 500, 'تعذر حفظ المستند.');

        try {
            return DB::transaction(fn (): TeacherDocument => TeacherDocument::create([
                'teacher_id' => $teacherId,
                'document_type' => $type,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $realMime,
                'size_bytes' => $file->getSize() ?: 0,
                'disk_path' => $path,
                'status' => DocumentStatus::Pending,
            ]));
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }
    }

    /**
     * حذف مستند (مع التحقق من الملكية)
     */
    public function delete(TeacherDocument $document, string $teacherId): void
    {
        abort_unless($document->isOwnedBy($teacherId), 403, 'غير مصرح بحذف هذا المستند.');
        abort_if($document->status === DocumentStatus::Approved, 422, 'لا يمكن حذف مستند تمت الموافقة عليه.');

        DB::transaction(function () use ($document): void {
            $document->delete();
        });

        Storage::disk(self::DISK)->delete($document->disk_path);
    }

    /**
     * تنزيل/عرض آمن (Stream)
     */
    public function stream(TeacherDocument $document, bool $download = false): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISK)->exists($document->disk_path), 404, 'الملف غير موجود.');

        $stream = Storage::disk(self::DISK)->readStream($document->disk_path);
        abort_unless(is_resource($stream), 404, 'الملف غير موجود.');

        $disposition = $download ? 'attachment' : 'inline';
        $safeName = str_replace(['"', "\r", "\n"], '', $document->original_name);

        return response()->stream(
            static function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            200,
            [
                'Content-Type' => $document->mime_type,
                'Content-Disposition' => $disposition.'; filename="'.$safeName.'"',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * قبول أو رفض مستند (أدمن)
     */
    public function review(
        TeacherDocument $document,
        string $adminId,
        DocumentStatus $status,
        ?string $reason = null,
    ): TeacherDocument {
        abort_if($document->status !== DocumentStatus::Pending, 422, 'المستند تمت مراجعته مسبقاً.');

        if ($status === DocumentStatus::Rejected && blank($reason)) {
            abort(422, 'سبب الرفض مطلوب عند رفض المستند.');
        }

        $document->update([
            'status' => $status,
            'rejection_reason' => $status === DocumentStatus::Rejected ? trim((string) $reason) : null,
            'reviewed_by' => $adminId,
            'reviewed_at' => now(),
        ]);

        return $document->fresh();
    }
}
