<?php

declare(strict_types=1);

namespace Modules\Admin\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Admin\DTOs\UpsertLookupDto;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\Subject;

interface AdminLookupRepositoryInterface
{
    public function allSubjects(): Collection;

    public function createSubject(UpsertLookupDto $dto): Subject;

    public function updateSubject(string $id, UpsertLookupDto $dto): Subject;

    public function deleteSubject(string $id): bool;

    public function allCurricula(): Collection;

    public function createCurriculum(UpsertLookupDto $dto): Curriculum;

    public function updateCurriculum(string $id, UpsertLookupDto $dto): Curriculum;

    public function deleteCurriculum(string $id): bool;

    public function allCodeSequences(): Collection;

    public function allParentLinks(): Collection;
}
