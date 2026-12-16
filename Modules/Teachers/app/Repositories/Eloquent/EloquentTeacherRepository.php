<?php

declare(strict_types=1);

namespace Modules\Teachers\Repositories\Eloquent;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Teachers\Models\Subject;
use Modules\Teachers\Repositories\Contracts\TeacherRepositoryInterface;

class EloquentTeacherRepository implements TeacherRepositoryInterface
{
    public function findPublicVisibleByIdentifier(string $identifier): ?Teacher
    {
        return Teacher::query()
            ->with(['subjects', 'curricula', 'pricing', 'introVideo', 'media'])
            ->where('approval_status', ApprovalStatus::Active->value)
            ->where('is_public_visible', true)
            ->where(function ($q) use ($identifier) {
                $q->where('teacher_code', strtoupper($identifier));
                if (Str::isUuid($identifier)) {
                    $q->orWhere('id', $identifier);
                }
            })
            ->first();
    }

    public function paginatePublicVisible(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return Teacher::query()
            ->with(['subjects', 'curricula', 'pricing', 'introVideo', 'media'])
            ->where('approval_status', ApprovalStatus::Active->value)
            ->where('is_public_visible', true)
            ->when(! empty($filters['subject']), function ($q) use ($filters) {
                $subject = (string) $filters['subject'];
                $q->whereHas('subjects', function ($sq) use ($subject) {
                    $sq->where('slug', $subject);
                    if (Str::isUuid($subject)) {
                        $sq->orWhere('subjects.id', $subject);
                    }
                });
            })
            ->when(! empty($filters['curriculum']), function ($q) use ($filters) {
                $curriculum = (string) $filters['curriculum'];
                $q->whereHas('curricula', function ($cq) use ($curriculum) {
                    $cq->where('slug', $curriculum);
                    if (Str::isUuid($curriculum)) {
                        $cq->orWhere('curricula.id', $curriculum);
                    }
                });
            })
            ->when(! empty($filters['stage']), function ($q) use ($filters) {
                $q->whereJsonContains('stages', (string) $filters['stage']);
            })
            ->when(! empty($filters['language']), function ($q) use ($filters) {
                $q->whereJsonContains('teaching_languages', (string) $filters['language']);
            })
            ->when(! empty($filters['q']), function ($q) use ($filters) {
                $term = '%'.trim((string) $filters['q']).'%';
                $q->where(function ($wq) use ($term) {
                    $wq->where('name', 'like', $term)
                        ->orWhere('specialty', 'like', $term)
                        ->orWhere('bio', 'like', $term);
                });
            })
            ->when(($filters['sort'] ?? 'newest') === 'experience',
                fn ($q) => $q->orderByDesc('years_of_experience'),
                fn ($q) => $q->orderByDesc('created_at')
            )
            ->paginate($perPage);
    }

    public function syncSubjects(Teacher $teacher, array $subjectIds): void
    {
        $syncPayload = [];
        foreach (array_unique($subjectIds) as $subjectId) {
            $syncPayload[$subjectId] = ['id' => (string) Str::uuid(), 'created_at' => now()];
        }

        $teacher->subjects()->sync($syncPayload);
    }

    public function activeSubjects(): Collection
    {
        return Subject::query()->where('is_active', true)->orderBy('name_ar')->get();
    }
}
