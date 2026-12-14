<?php

declare(strict_types=1);

namespace Modules\Teachers\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Auth\Models\Teacher;

interface TeacherRepositoryInterface
{
    public function findPublicVisibleByIdentifier(string $identifier): ?Teacher;

    public function paginatePublicVisible(array $filters, int $perPage = 15): LengthAwarePaginator;

    public function syncSubjects(Teacher $teacher, array $subjectIds): void;

    public function activeSubjects(): Collection;
}
