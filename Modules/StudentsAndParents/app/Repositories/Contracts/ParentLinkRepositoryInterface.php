<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Repositories\Contracts;

use Illuminate\Support\Collection;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\StudentsAndParents\Models\ParentStudentLink;

interface ParentLinkRepositoryInterface
{
    public function findStudentByCode(string $studentCode): ?Student;

    public function findActiveLink(string $parentId, string $studentId): ?ParentStudentLink;

    public function createOrReactivateLink(ParentGuardian $parent, Student $student): ParentStudentLink;

    public function activeCurricula(): Collection;
}
