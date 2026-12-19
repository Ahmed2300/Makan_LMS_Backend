<?php

declare(strict_types=1);

namespace Modules\Teachers\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\LinkStatus;

class DirectoryExclusivityResolver
{
    /**
     * Resolve subject exclusivity context for a directory viewer (BR-DIR-EXCL).
     *
     * @return array{
     *     is_scoped_viewer: bool,
     *     own_teacher_ids: array<int, string>,
     *     locked_subject_ids: array<int, string>,
     *     locked_specialties: array<int, string>
     * }
     */
    public function resolve(?Authenticatable $viewer): array
    {
        if (! $viewer instanceof Student && ! $viewer instanceof ParentGuardian) {
            return [
                'is_scoped_viewer' => false,
                'own_teacher_ids' => [],
                'locked_subject_ids' => [],
                'locked_specialties' => [],
            ];
        }

        $ownTeacherIds = $this->resolveOwnTeacherIds($viewer);
        if ($ownTeacherIds === []) {
            return [
                'is_scoped_viewer' => true,
                'own_teacher_ids' => [],
                'locked_subject_ids' => [],
                'locked_specialties' => [],
            ];
        }

        $ownTeachers = Teacher::query()
            ->with(['subjects:id,name_ar'])
            ->whereIn('id', $ownTeacherIds)
            ->get(['id', 'specialty']);

        $lockedSubjectIds = [];
        $lockedSpecialties = [];

        foreach ($ownTeachers as $teacher) {
            foreach ($teacher->subjects as $subject) {
                $lockedSubjectIds[] = (string) $subject->id;
                $normalizedSubjectName = $this->normalizeSpecialty($subject->name_ar);
                if ($normalizedSubjectName !== null) {
                    $lockedSpecialties[] = $normalizedSubjectName;
                }
            }

            $normalizedSpecialty = $this->normalizeSpecialty($teacher->specialty);
            if ($normalizedSpecialty !== null) {
                $lockedSpecialties[] = $normalizedSpecialty;
            }
        }

        return [
            'is_scoped_viewer' => true,
            'own_teacher_ids' => array_values(array_unique($ownTeacherIds)),
            'locked_subject_ids' => array_values(array_unique($lockedSubjectIds)),
            'locked_specialties' => array_values(array_unique($lockedSpecialties)),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function resolveOwnTeacherIds(Student|ParentGuardian $viewer): array
    {
        if ($viewer instanceof Student) {
            return $viewer->origin_teacher_id
                ? [(string) $viewer->origin_teacher_id]
                : [];
        }

        $ids = DB::table('parent_student_links')
            ->join('students', 'students.id', '=', 'parent_student_links.student_id')
            ->where('parent_student_links.parent_id', $viewer->id)
            ->where('parent_student_links.status', LinkStatus::Active->value)
            ->whereNull('parent_student_links.revoked_at')
            ->whereNull('students.deleted_at')
            ->whereNotNull('students.origin_teacher_id')
            ->pluck('students.origin_teacher_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $parentOriginTeacherId = $viewer->account_settings['origin_teacher_id'] ?? null;
        if (is_string($parentOriginTeacherId) && $parentOriginTeacherId !== '') {
            $ids[] = $parentOriginTeacherId;
        }

        return array_values(array_unique($ids));
    }

    private function normalizeSpecialty(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value), 'UTF-8');

        return $normalized !== '' ? $normalized : null;
    }
}
