<?php

namespace Modules\Teachers\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Teachers\Models\TeacherDocument;

/**
 * @property-read TeacherDocument $resource
 */
class TeacherDocumentResource extends JsonResource
{
    /**
     * تحويل المورد إلى مصفوفة.
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isAdmin = $user && method_exists($user, 'hasRole')
            ? $user->hasRole('admin')
            : ($user->role ?? null) === 'admin';

        return [
            'id' => $this->id,
            'teacher_id' => $this->teacher_id,

            // النوع + التسمية العربية
            'document_type' => $this->document_type?->value,
            'document_label' => $this->document_type?->label(),

            // بيانات الملف
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => (int) $this->size_bytes,
            'size_human' => $this->humanSize(),

            // الحالة
            'status' => $this->status?->value,
            'status_label' => $this->statusLabel(),
            'rejection_reason' => $this->rejection_reason,

            // بيانات المراجعة
            'reviewed_by' => $this->reviewed_by,
            'reviewer_name' => $this->whenLoaded(
                'reviewer',
                fn () => $this->reviewer?->name
            ),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),

            // الطوابع الزمنية
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),

            // روابط آمنة (لا نُعيد disk_path أبداً)
            'file_url' => $this->fileUrl($request, $isAdmin),
            'download_url' => $this->fileUrl($request, $isAdmin).'?download=1',

            // أعلام مساعدة للواجهة
            'can_delete' => $this->canBeDeleted($user),
            'can_review' => $isAdmin && $this->status?->value === 'pending',

            // علاقة المدرس (تظهر فقط عند تحميلها مسبقاً)
            'teacher' => $this->whenLoaded('teacher', fn () => [
                'id' => $this->teacher?->id,
                'name' => $this->teacher?->name,
                'email' => $this->teacher?->email,
                'phone' => $this->teacher?->phone,
            ]),
        ];
    }

    /**
     * إضافات تُرفق مع المورد دائماً (خارج data).
     */
    public function with(Request $request): array
    {
        return [
            'meta' => [
                'allowed_types' => [
                    'application/pdf',
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                ],
                'max_size_bytes' => 5 * 1024 * 1024, // 5MB
            ],
        ];
    }

    /**
     * حجم مقروء للإنسان.
     */
    private function humanSize(): string
    {
        $bytes = (int) $this->size_bytes;
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, 2).' '.$units[$i];
    }

    /**
     * تسمية الحالة بالعربية.
     */
    private function statusLabel(): ?string
    {
        return match ($this->status?->value) {
            'pending' => 'قيد المراجعة',
            'approved' => 'مقبول',
            'rejected' => 'مرفوض',
            default => null,
        };
    }

    /**
     * رابط الملف الموحّد حسب الدور.
     */
    private function fileUrl(Request $request, bool $isAdmin): ?string
    {
        if (! $this->id) {
            return null;
        }

        if ($isAdmin) {
            return url("/api/v1/admin/teachers/{$this->teacher_id}/documents/{$this->id}/file");
        }

        return url("/api/v1/teacher/documents/{$this->id}/file");
    }

    /**
     * هل يمكن للمستخدم الحالي حذف المستند؟
     */
    private function canBeDeleted($user): bool
    {
        if (! $user) {
            return false;
        }

        // المدرس المالك فقط، وبشرط ألا يكون معتمداً
        $isOwner = ($user->id ?? null) === $this->teacher_id;

        return $isOwner && $this->status?->value !== 'approved';
    }
}
