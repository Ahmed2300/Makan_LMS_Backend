<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Repositories\Eloquent;

use Illuminate\Support\Collection;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Shared\Enums\LinkStatus;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\StudentsAndParents\Models\ParentStudentLink;
use Modules\StudentsAndParents\Repositories\Contracts\ParentLinkRepositoryInterface;

class EloquentParentLinkRepository implements ParentLinkRepositoryInterface
{
    public function findStudentByCode(string $studentCode): ?Student
    {
        return Student::query()
            ->where('student_code', strtoupper(trim($studentCode)))
            ->first();
    }

    public function findActiveLink(string $parentId, string $studentId): ?ParentStudentLink
    {
        return ParentStudentLink::query()
            ->where('parent_id', $parentId)
            ->where('student_id', $studentId)
            ->where('status', LinkStatus::Active->value)
            ->first();
    }

    public function createOrReactivateLink(ParentGuardian $parent, Student $student): ParentStudentLink
    {
        return ParentStudentLink::query()->updateOrCreate(
            ['parent_id' => $parent->id, 'student_id' => $student->id],
            [
                'status' => LinkStatus::Active,
                'linked_at' => now(),
                'revoked_at' => null,
            ]
        );
    }

    public function activeCurricula(): Collection
    {
        return Curriculum::query()->where('is_active', true)->orderBy('name_ar')->get();
    }
}
