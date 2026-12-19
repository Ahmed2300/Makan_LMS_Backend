<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Services\IdentityUniquenessService;
use Modules\Notifications\Services\InAppNotificationService;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\AccountRegistered;
use Modules\StudentsAndParents\Models\ParentStudentLink;
use Modules\StudentsAndParents\Repositories\Contracts\ParentLinkRepositoryInterface;

class ParentStudentService
{
    public function __construct(
        private readonly ParentLinkRepositoryInterface $links,
        private readonly AuditLoggerContract $audit,
        private readonly IdentityUniquenessService $a03Guard,
        private readonly CodeGeneratorContract $codes,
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

        app(InAppNotificationService::class)->notify(
            recipientGuard: 'student',
            recipientId: $student->id,
            category: 'children',
            iconType: 'link',
            title: 'تم ربط حسابك بحساب ولي الأمر',
            body: "تم ربط حسابك بحساب ولي الأمر ({$parent->name}) بنجاح.",
            ctaLabel: 'فتح لوحة الطالب',
            ctaHref: '/student/dashboard',
            meta: ['parent_id' => $parent->id, 'parent_code' => $parent->parent_code],
        );

        return $link;
    }

    public function listLinkedChildren(ParentGuardian $parent): Collection
    {
        return Student::query()
            ->select('students.*')
            ->join('parent_student_links', 'parent_student_links.student_id', '=', 'students.id')
            ->where('parent_student_links.parent_id', $parent->id)
            ->where('parent_student_links.status', 'ACTIVE')
            ->with('curriculum')
            ->orderBy('students.created_at', 'desc')
            ->get()
            ->map(fn (Student $student): array => [
                'id' => $student->id,
                'student_code' => $student->student_code,
                'name' => $student->name,
                'birth_date' => $student->birth_date?->toDateString(),
                'grade_level' => $student->grade_level,
                'curriculum' => $student->curriculum,
            ]);
    }

    public function getLinkedChildDetails(ParentGuardian $parent, string $studentId): ?array
    {
        $link = $this->links->findActiveLink($parent->id, $studentId);
        if (! $link) {
            return null;
        }

        $student = Student::query()
            ->with([
                'curriculum',
                'originTeacher.subjects',
                'originTeacher.curricula',
                'originTeacher.pricing',
            ])
            ->find($studentId);

        if (! $student) {
            return null;
        }

        $settings = is_array($student->account_settings) ? $student->account_settings : [];
        $teacher = $student->originTeacher;
        $minPricing = $teacher?->pricing?->sortBy('price_per_session')->first();

        return [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'name' => $student->name,
            'birth_date' => $student->birth_date?->toDateString(),
            'grade_level' => $student->grade_level,
            'curriculum' => $student->curriculum?->name_ar
                ?? (is_string($settings['curriculum'] ?? null) ? $settings['curriculum'] : null),
            'location' => is_string($settings['location'] ?? null) ? $settings['location'] : null,
            'joined_at' => $student->created_at?->toIso8601String(),
            'origin_teacher' => $teacher ? [
                'id' => $teacher->id,
                'teacher_code' => $teacher->teacher_code,
                'name' => $teacher->name,
                'specialty' => $teacher->specialty,
                'avatar_url' => $teacher->avatar_url,
                'gender' => is_array($teacher->account_settings) ? ($teacher->account_settings['gender'] ?? null) : null,
                'subjects' => $teacher->subjects->pluck('name_ar')->values()->all(),
                'curricula' => $teacher->curricula->pluck('name_ar')->values()->all(),
                'price_per_session' => $minPricing ? (float) $minPricing->price_per_session : null,
                'currency' => $minPricing?->currency,
            ] : null,
        ];
    }

    public function unlinkChild(ParentGuardian $parent, string $studentId): bool
    {
        $link = $this->links->findActiveLink($parent->id, $studentId);
        if (! $link) {
            return false;
        }

        $link->status = 'REVOKED';
        $link->save();

        $this->audit->log(
            action: 'parent.unlinked_student',
            actorType: 'parent',
            actorId: $parent->id,
            targetType: 'student',
            targetId: $studentId,
        );

        return true;
    }

    /**
     * @return array{student: array<string, mixed>, link: ParentStudentLink}
     */
    public function createChildStudent(ParentGuardian $parent, array $data, ?string $ip = null): array
    {
        $normalized = ['email_normalized' => null, 'phone_e164' => null];
        if (! empty($data['email']) || ! empty($data['phone'])) {
            $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
                $data['email'] ?? null,
                $data['phone'] ?? null,
                GuardType::Student,
                $ip
            );
        }

        $originTeacher = null;
        if (! empty($data['referral_code'])) {
            $resolved = $this->codes->validateReferralCode((string) $data['referral_code']);
            if (! $resolved || $resolved['type'] !== 'teacher') {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'message' => 'Invalid teacher referral code.',
                ], 422));
            }
            $originTeacher = Teacher::query()->findOrFail($resolved['owner_id']);
        } elseif (! empty($parent->account_settings['origin_teacher_id'])) {
            $originTeacher = Teacher::query()->find((string) $parent->account_settings['origin_teacher_id']);
        }

        return DB::transaction(function () use ($parent, $data, $normalized, $originTeacher, $ip): array {
            $studentCode = $originTeacher
                ? $this->codes->nextCode('student:teacher:'.$originTeacher->id, $originTeacher->teacher_code.'-S', 4)
                : $this->codes->nextCode('student:direct', 'STD-', 4);

            $student = Student::query()->create([
                'student_code' => $studentCode,
                'origin_teacher_id' => $originTeacher?->id,
                'curriculum_id' => $data['curriculum_id'] ?? null,
                'name' => $data['name'],
                'grade_level' => $data['grade_level'],
                'birth_date' => $data['birth_date'],
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make($data['password']),
                'must_change_password' => false,
                'account_settings' => [],
                'consent_at' => now(),
            ]);

            $link = $this->links->createOrReactivateLink($parent, $student);

            $this->audit->log(
                action: 'parent.created_child_student',
                actorType: 'parent',
                actorId: $parent->id,
                targetType: 'student',
                targetId: $student->id,
                meta: ['student_code' => $studentCode],
            );

            event(new AccountRegistered(
                guard: 'student',
                userId: $student->id,
                email: $student->email_normalized,
                name: $student->name,
                roleLabelAr: 'طالب',
                requiresApproval: false,
                meta: ['student_code' => $studentCode, 'parent_id' => $parent->id],
                ip: $ip,
            ));

            return [
                'student' => [
                    'id' => $student->id,
                    'student_code' => $student->student_code,
                    'name' => $student->name,
                    'birth_date' => $student->birth_date?->toDateString(),
                    'grade_level' => $student->grade_level,
                    'curriculum_id' => $student->curriculum_id,
                ],
                'link' => $link,
            ];
        });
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

    public function updateAccountPassword(Authenticatable $user, string $newPassword): void
    {
        $user->password_hash = Hash::make($newPassword);

        if ($user instanceof Student && $user->must_change_password) {
            $user->must_change_password = false;
        }

        $user->save();

        $actorType = method_exists($user, 'guardName') ? $user->guardName() : 'user';
        $actorId = (string) $user->getAuthIdentifier();

        $this->audit->log(
            action: 'account.password_updated',
            actorType: $actorType,
            actorId: $actorId,
            targetType: $actorType,
            targetId: $actorId,
        );
    }

    public function dashboardFor(Authenticatable $user): array
    {
        $baseUrl = rtrim((string) config('makan.frontend_url'), '/');

        if ($user instanceof Agent) {
            $referredTeachers = $user->teachers()
                ->latest()
                ->get(['id', 'name', 'teacher_code', 'specialty', 'approval_status', 'created_at']);

            return [
                'guard' => 'agent',
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email_normalized,
                'phone' => $user->phone_e164,
                'display_code' => $user->agent_code,
                'approval_status' => $user->approval_status->value,
                'payout_mode' => $user->payout_mode->value,
                'referral_link' => $user->agent_code ? $baseUrl.'/teacher/register?ref='.$user->agent_code : null,
                'followers_count' => $referredTeachers->count(),
                'active_teachers_count' => $referredTeachers->filter(fn ($t) => $t->approval_status?->value === 'ACTIVE')->count(),
                'pending_teachers_count' => $referredTeachers->filter(fn ($t) => $t->approval_status?->value === 'PENDING_APPROVAL')->count(),
                'teachers' => $referredTeachers->map(fn ($t): array => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'teacher_code' => $t->teacher_code,
                    'specialty' => $t->specialty,
                    'approval_status' => $t->approval_status?->value ?? (string) $t->approval_status,
                    'created_at' => $t->created_at?->toIso8601String(),
                ])->values(),
                'created_at' => $user->created_at?->toIso8601String(),
                'avatar_url' => $user->avatar_url,
                'cover_url' => $user->cover_url,
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        if ($user instanceof Teacher) {
            $referredStudents = $user->originatedStudents()
                ->latest()
                ->get(['id', 'student_code', 'name', 'grade_level', 'created_at']);

            return [
                'guard' => 'teacher',
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email_normalized,
                'phone' => $user->phone_e164,
                'display_code' => $user->teacher_code,
                'approval_status' => $user->approval_status->value,
                'is_public_visible' => $user->is_public_visible,
                'referral_link' => $user->teacher_code ? $baseUrl.'/register/student?ref='.$user->teacher_code : null,
                'followers_count' => $referredStudents->count(),
                'subjects_count' => $user->subjects()->count(),
                'students' => $referredStudents->map(fn (Student $s): array => [
                    'id' => $s->id,
                    'student_code' => $s->student_code,
                    'name' => $s->name,
                    'grade_level' => $s->grade_level,
                    'created_at' => $s->created_at?->toIso8601String(),
                ])->values(),
                'created_at' => $user->created_at?->toIso8601String(),
                'avatar_url' => $user->avatar_url,
                'cover_url' => $user->cover_url,
                'account_settings' => $user->account_settings ?? [],
            ];
        }

        if ($user instanceof Student) {
            $linkedParents = ParentGuardian::query()
                ->select('parents.id', 'parents.name', 'parents.parent_code')
                ->join('parent_student_links', 'parent_student_links.parent_id', '=', 'parents.id')
                ->where('parent_student_links.student_id', $user->id)
                ->where('parent_student_links.status', 'ACTIVE')
                ->get()
                ->map(fn (ParentGuardian $p): array => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'parent_code' => $p->parent_code,
                ])
                ->values()
                ->all();

            return [
                'guard' => 'student',
                'id' => $user->id,
                'name' => $user->name,
                'display_code' => $user->student_code,
                'grade_level' => $user->grade_level,
                'must_change_password' => $user->must_change_password,
                'origin_teacher_id' => $user->origin_teacher_id,
                'linked_parents' => $linkedParents,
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
