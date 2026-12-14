<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\StudentsAndParents\Models\ParentStudentLink;
use Modules\StudentsAndParents\Repositories\Contracts\ParentLinkRepositoryInterface;

class ParentStudentService
{
    public function __construct(
        private readonly ParentLinkRepositoryInterface $links,
        private readonly AuditLoggerContract $audit,
    ) {}

    public function linkByStudentCode(ParentGuardian $parent, string $studentCode): ?ParentStudentLink
    {
        $student = $this->links->findStudentByCode($studentCode);
        if (! $student) {
            return null;
        }

        $link = $this->links->createOrReactivateLink($parent, $student);

        $this->audit->log(
            action: 'parent.linked_student',
            actorType: 'parent',
            actorId: $parent->id,
            targetType: 'student',
            targetId: $student->id,
            meta: ['student_code' => $student->student_code],
        );

        return $link;
    }

    public function resetChildPassword(ParentGuardian $parent, string $studentId, string $newPassword): ?Student
    {
        $link = $this->links->findActiveLink($parent->id, $studentId);
        if (! $link) {
            return null;
        }

        $student = Student::query()->find($studentId);
        if (! $student) {
            return null;
        }

        DB::transaction(function () use ($parent, $student, $newPassword): void {
            $student->password_hash = Hash::make($newPassword);
            $student->must_change_password = true;
            $student->save();
            $student->tokens()->delete();

            $this->audit->log(
                action: 'student.password_reset_by_parent',
                actorType: 'parent',
                actorId: $parent->id,
                targetType: 'student',
                targetId: $student->id,
            );
        });

        return $student->fresh();
    }

    public function updateAccountSettings(Authenticatable $user, array $settings): array
    {
        $merged = array_merge($user->account_settings ?? [], $settings);
        $user->account_settings = $merged;
        $user->save();

        return $merged;
    }

    public function dashboardFor(Authenticatable $user): array
    {
        $baseUrl = rtrim((string) config('makan.frontend_url'), '/');

        if ($user instanceof Agent) {
            return [
                'guard' => 'agent',
                'id' => $user->id,
                'name' => $user->name,
                'display_code' => $user->agent_code,
                'approval_status' => $user->approval_status->value,
                'payout_mode' => $user->payout_mode->value,
                'referral_link' => $user->agent_code ? $baseUrl.'/teacher/register?ref='.$user->agent_code : null,
                'followers_count' => $user->teachers()->count(),
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        if ($user instanceof Teacher) {
            return [
                'guard' => 'teacher',
                'id' => $user->id,
                'name' => $user->name,
                'display_code' => $user->teacher_code,
                'approval_status' => $user->approval_status->value,
                'is_public_visible' => $user->is_public_visible,
                'referral_link' => $baseUrl.'/student/register?ref='.$user->teacher_code,
                'followers_count' => $user->originatedStudents()->count(),
                'subjects_count' => $user->subjects()->count(),
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        if ($user instanceof Student) {
            return [
                'guard' => 'student',
                'id' => $user->id,
                'name' => $user->name,
                'display_code' => $user->student_code,
                'grade_level' => $user->grade_level,
                'must_change_password' => $user->must_change_password,
                'origin_teacher_id' => $user->origin_teacher_id,
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        if ($user instanceof ParentGuardian) {
            return [
                'guard' => 'parent',
                'id' => $user->id,
                'name' => $user->name,
                'display_code' => $user->parent_code,
                'linked_students' => $user->students()->wherePivot('status', 'ACTIVE')->get()->map(fn ($s) => [
                    'id' => $s->id,
                    'student_code' => $s->student_code,
                    'name' => $s->name,
                    'grade_level' => $s->grade_level,
                ]),
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        return [
            'guard' => method_exists($user, 'guardName') ? $user->guardName() : 'admin',
            'id' => $user->id,
            'name' => $user->name,
            'account_settings' => $user->account_settings ?? [],
        ];
    }

    public function listCurricula()
    {
        return $this->links->activeCurricula();
    }
}
