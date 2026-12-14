<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Eloquent;

use Illuminate\Support\Collection;
use Modules\Admin\DTOs\UpsertLookupDto;
use Modules\Admin\Repositories\Contracts\AdminLookupRepositoryInterface;
use Modules\Referrals\Models\CodeSequence;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\StudentsAndParents\Models\ParentStudentLink;
use Modules\Teachers\Models\Subject;

class EloquentAdminLookupRepository implements AdminLookupRepositoryInterface
{
    public function allSubjects(): Collection
    {
        return Subject::query()->orderBy('name_ar')->get();
    }

    public function createSubject(UpsertLookupDto $dto): Subject
    {
        return Subject::query()->create([
            'slug' => $dto->slug,
            'name_ar' => $dto->nameAr,
            'name_en' => $dto->nameEn,
            'is_active' => $dto->isActive,
        ]);
    }

    public function updateSubject(string $id, UpsertLookupDto $dto): Subject
    {
        $subject = Subject::query()->findOrFail($id);
        $subject->update([
            'slug' => $dto->slug,
            'name_ar' => $dto->nameAr,
            'name_en' => $dto->nameEn,
            'is_active' => $dto->isActive,
        ]);

        return $subject->fresh();
    }

    public function deleteSubject(string $id): bool
    {
        return Subject::query()->where('id', $id)->delete() > 0;
    }

    public function allCurricula(): Collection
    {
        return Curriculum::query()->orderBy('name_ar')->get();
    }

    public function createCurriculum(UpsertLookupDto $dto): Curriculum
    {
        return Curriculum::query()->create([
            'slug' => $dto->slug,
            'name_ar' => $dto->nameAr,
            'name_en' => $dto->nameEn,
            'is_active' => $dto->isActive,
        ]);
    }

    public function updateCurriculum(string $id, UpsertLookupDto $dto): Curriculum
    {
        $curriculum = Curriculum::query()->findOrFail($id);
        $curriculum->update([
            'slug' => $dto->slug,
            'name_ar' => $dto->nameAr,
            'name_en' => $dto->nameEn,
            'is_active' => $dto->isActive,
        ]);

        return $curriculum->fresh();
    }

    public function deleteCurriculum(string $id): bool
    {
        return Curriculum::query()->where('id', $id)->delete() > 0;
    }

    public function allCodeSequences(): Collection
    {
        return CodeSequence::query()->orderBy('scope_key')->get();
    }

    public function allParentLinks(): Collection
    {
        return ParentStudentLink::query()->orderByDesc('created_at')->get();
    }
}
