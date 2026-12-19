<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Admin\DTOs\AccountActionDto;
use Modules\Admin\Http\Resources\AdminResource;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Services\IdentityUniquenessService;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Contracts\IdentityLookupContract;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Enums\PayoutMode;
use Modules\Shared\Events\AccountModerated;
use Spatie\Permission\Models\Role;

class AdminUserManagementService
{
    public function __construct(
        private readonly IdentityLookupContract $identities,
        private readonly IdentityUniquenessService $a03Guard,
        private readonly AuditLoggerContract $audit,
        private readonly CodeGeneratorContract $codes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function listAdmins(Admin $actor, int $perPage = 25): array
    {
        $actorRank = $this->resolveAdminRoleRank($actor);

        $paginator = Admin::query()
            ->with('roles')
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($perPage);

        $items = collect($paginator->items())
            ->map(function (Admin $a) use ($actor, $actorRank): array {
                $isSelf = $a->id === $actor->id;
                $canManage = ! $isSelf && $actorRank > $this->resolveAdminRoleRank($a);

                return (new AdminResource($a, $isSelf, $canManage))->resolve();
            })
            ->values()
            ->all();

        return [
            'items' => $items,
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAdmin(Admin $actor, array $data, ?string $ip = null): Admin
    {
        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            (string) $data['email'],
            (string) $data['phone'],
            GuardType::Admin,
            $ip
        );

        $requestedRole = (string) ($data['rbac_role'] ?? $data['role'] ?? 'super_admin');
        $spatieRoleMap = [
            'moderator' => 'operations_manager',
            'support' => 'support_agent',
        ];
        $spatieRoleName = $spatieRoleMap[$requestedRole] ?? $requestedRole;

        return DB::transaction(function () use ($actor, $data, $normalized, $requestedRole, $spatieRoleName, $ip): Admin {
            $newAdmin = Admin::query()->create([
                'name' => trim((string) $data['name']),
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make((string) $data['password']),
                'two_factor_secret' => '',
                'rbac_role' => $requestedRole,
                'is_active' => true,
                'account_settings' => [],
            ]);

            if (Role::query()->where('name', $spatieRoleName)->where('guard_name', 'admin')->exists()) {
                $newAdmin->assignRole($spatieRoleName);
            }

            $this->audit->log(
                action: 'admin.created',
                actorType: 'admin',
                actorId: $actor->id,
                targetType: 'admin',
                targetId: $newAdmin->id,
                meta: ['rbac_role' => $requestedRole, 'spatie_role' => $spatieRoleName, 'email' => $newAdmin->email_normalized],
                ip: $ip,
            );

            return $newAdmin;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createPlatformUser(Admin $actor, array $data, ?string $ip = null): array
    {
        $guard = GuardType::from((string) $data['guard']);
        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            (string) $data['email'],
            (string) $data['phone'],
            $guard,
            $ip
        );

        $autoApprove = (bool) ($data['auto_approve'] ?? true);
        $status = $autoApprove ? ApprovalStatus::Active : ApprovalStatus::PendingApproval;

        return DB::transaction(function () use ($actor, $guard, $data, $normalized, $status, $autoApprove, $ip): array {
            $name = trim((string) $data['name']);
            $passwordHash = Hash::make((string) $data['password']);

            if ($guard === GuardType::Agent) {
                $code = $autoApprove ? $this->codes->nextCode('agent', 'AG-', 4) : null;
                $user = Agent::query()->create([
                    'agent_code' => $code,
                    'name' => $name,
                    'email_normalized' => $normalized['email_normalized'],
                    'phone_e164' => $normalized['phone_e164'],
                    'password_hash' => $passwordHash,
                    'payout_mode' => PayoutMode::DirectToTeachers,
                    'approval_status' => $status,
                    'account_settings' => [],
                    'consent_at' => now(),
                ]);
                $displayCode = $user->agent_code;
            } elseif ($guard === GuardType::Teacher) {
                $code = $this->codes->nextCode('teacher:direct', 'MK-T', 3);
                $user = Teacher::query()->create([
                    'teacher_code' => $code,
                    'name' => $name,
                    'email_normalized' => $normalized['email_normalized'],
                    'phone_e164' => $normalized['phone_e164'],
                    'password_hash' => $passwordHash,
                    'specialty' => $data['specialty'] ?? null,
                    'is_public_visible' => $autoApprove,
                    'approval_status' => $status,
                    'account_settings' => [],
                    'consent_at' => now(),
                ]);
                $displayCode = $user->teacher_code;
            } elseif ($guard === GuardType::Parent) {
                $code = $this->codes->nextCode('parent', 'PAR-', 4);
                $user = ParentGuardian::query()->create([
                    'parent_code' => $code,
                    'name' => $name,
                    'email_normalized' => $normalized['email_normalized'],
                    'phone_e164' => $normalized['phone_e164'],
                    'password_hash' => $passwordHash,
                    'preferred_channel' => 'whatsapp',
                    'account_settings' => [],
                    'consent_at' => now(),
                ]);
                $displayCode = $user->parent_code;
            } else {
                $code = $this->codes->nextCode('student:direct', 'STD-', 4);
                $user = Student::query()->create([
                    'student_code' => $code,
                    'name' => $name,
                    'email_normalized' => $normalized['email_normalized'],
                    'phone_e164' => $normalized['phone_e164'],
                    'password_hash' => $passwordHash,
                    'grade_level' => trim((string) ($data['grade_level'] ?? 'الصف الأول الإعدادي')),
                    'account_settings' => [],
                    'consent_at' => now(),
                ]);
                $displayCode = $user->student_code;
            }

            $this->audit->log(
                action: 'admin.user.created',
                actorType: 'admin',
                actorId: $actor->id,
                targetType: $guard->value,
                targetId: (string) $user->id,
                meta: ['guard' => $guard->value, 'display_code' => $displayCode, 'email' => $normalized['email_normalized']],
                ip: $ip,
            );

            return [
                'id' => $user->id,
                'guard' => $guard->value,
                'name' => $user->name,
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'display_code' => $displayCode,
                'approval_status' => $status->value,
                'created_at' => $user->created_at?->toIso8601String(),
            ];
        });
    }

    public function list(?string $guard = null, ?string $status = null): array
    {
        $guards = $guard ? [GuardType::from($guard)] : GuardType::userGuards();
        $results = [];

        $teacherCountsByAgent = in_array(GuardType::Agent, $guards, true)
            ? DB::table('teachers')
                ->whereNull('deleted_at')
                ->whereNotNull('agent_id')
                ->selectRaw('agent_id, COUNT(*) as total')
                ->groupBy('agent_id')
                ->pluck('total', 'agent_id')
                ->map(fn ($c): int => (int) $c)
                ->all()
            : [];

        $studentCountsByTeacher = in_array(GuardType::Teacher, $guards, true)
            ? DB::table('students')
                ->whereNull('deleted_at')
                ->whereNotNull('origin_teacher_id')
                ->selectRaw('origin_teacher_id, COUNT(*) as total')
                ->groupBy('origin_teacher_id')
                ->pluck('total', 'origin_teacher_id')
                ->map(fn ($c): int => (int) $c)
                ->all()
            : [];

        $childrenCountsByParent = in_array(GuardType::Parent, $guards, true)
            ? DB::table('parent_student_links')
                ->join('students', 'students.id', '=', 'parent_student_links.student_id')
                ->where('parent_student_links.status', 'ACTIVE')
                ->whereNull('parent_student_links.revoked_at')
                ->whereNull('students.deleted_at')
                ->selectRaw('parent_student_links.parent_id, COUNT(*) as total')
                ->groupBy('parent_student_links.parent_id')
                ->pluck('total', 'parent_id')
                ->map(fn ($c): int => (int) $c)
                ->all()
            : [];

        foreach ($guards as $g) {
            $rows = DB::table($g->table())
                ->whereNull('deleted_at')
                ->when($status && in_array($g, [GuardType::Agent, GuardType::Teacher], true), fn ($q) => $q->where('approval_status', $status))
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(function ($row) use ($g, $teacherCountsByAgent, $studentCountsByTeacher, $childrenCountsByParent) {
                    unset($row->password_hash, $row->two_factor_secret);
                    $row->guard = $g->value;
                    $row->referred_teachers_count = $g === GuardType::Agent
                        ? ($teacherCountsByAgent[$row->id] ?? 0)
                        : null;
                    $row->referred_students_count = $g === GuardType::Teacher
                        ? ($studentCountsByTeacher[$row->id] ?? 0)
                        : null;
                    $row->linked_children_count = $g === GuardType::Parent
                        ? ($childrenCountsByParent[$row->id] ?? 0)
                        : null;

                    return $row;
                })
                ->all();
            $results = array_merge($results, $rows);
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPlatformUser(GuardType $guard, string $id): array
    {
        $target = $this->identities->findByGuardAndId($guard, $id);
        if (! $target || $target instanceof Admin) {
            abort(404, 'Account not found.');
        }

        return $this->formatPlatformUser($guard, $target);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updatePlatformUser(
        Admin $actor,
        GuardType $guard,
        string $id,
        array $data,
        ?string $ip = null,
    ): array {
        $target = $this->identities->findByGuardAndId($guard, $id);
        if (! $target || $target instanceof Admin) {
            abort(404, 'Account not found.');
        }

        $rawEmail = array_key_exists('email', $data) && $data['email'] !== null && trim((string) $data['email']) !== ''
            ? (string) $data['email']
            : null;
        $rawPhone = array_key_exists('phone', $data) && $data['phone'] !== null && trim((string) $data['phone']) !== ''
            ? (string) $data['phone']
            : null;

        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            $rawEmail,
            $rawPhone,
            $guard,
            $ip,
            $guard,
            $id,
        );

        return DB::transaction(function () use ($actor, $guard, $target, $data, $normalized, $ip): array {
            $changedFields = ['name', 'email_normalized', 'phone_e164'];

            $target->name = trim((string) $data['name']);
            $target->email_normalized = $normalized['email_normalized'];
            $target->phone_e164 = $normalized['phone_e164'];

            if ($target instanceof Agent) {
                if (array_key_exists('payout_mode', $data) && $data['payout_mode'] !== null) {
                    $target->payout_mode = PayoutMode::from((string) $data['payout_mode']);
                    $changedFields[] = 'payout_mode';
                }
                if (array_key_exists('expected_teachers_count', $data)) {
                    $target->expected_teachers_count = $data['expected_teachers_count'] !== null
                        ? (int) $data['expected_teachers_count']
                        : null;
                    $changedFields[] = 'expected_teachers_count';
                }
            } elseif ($target instanceof Teacher) {
                foreach (['specialty', 'bio', 'instapay_handle'] as $textField) {
                    if (array_key_exists($textField, $data)) {
                        $target->{$textField} = $data[$textField] !== null && trim((string) $data[$textField]) !== ''
                            ? trim((string) $data[$textField])
                            : null;
                        $changedFields[] = $textField;
                    }
                }
                if (array_key_exists('years_of_experience', $data)) {
                    $target->years_of_experience = $data['years_of_experience'] !== null
                        ? (int) $data['years_of_experience']
                        : null;
                    $changedFields[] = 'years_of_experience';
                }
                if (array_key_exists('price_per_session', $data)) {
                    $target->price_per_session = $data['price_per_session'] !== null
                        ? (float) $data['price_per_session']
                        : null;
                    $changedFields[] = 'price_per_session';
                }
                if (array_key_exists('stages', $data) && is_array($data['stages'])) {
                    $target->stages = array_values(array_filter(array_map('trim', $data['stages'])));
                    $changedFields[] = 'stages';
                }
                if (array_key_exists('teaching_languages', $data) && is_array($data['teaching_languages'])) {
                    $target->teaching_languages = array_values(array_filter(array_map('trim', $data['teaching_languages'])));
                    $changedFields[] = 'teaching_languages';
                }
                if (array_key_exists('is_public_visible', $data)) {
                    $target->is_public_visible = (bool) $data['is_public_visible'];
                    $changedFields[] = 'is_public_visible';
                }
                if (array_key_exists('gender', $data) && $data['gender'] !== null) {
                    $settings = is_array($target->account_settings) ? $target->account_settings : [];
                    $settings['gender'] = (string) $data['gender'];
                    $target->account_settings = $settings;
                    $changedFields[] = 'gender';
                }
            } elseif ($target instanceof ParentGuardian) {
                if (array_key_exists('preferred_channel', $data) && $data['preferred_channel'] !== null) {
                    $target->preferred_channel = (string) $data['preferred_channel'];
                    $changedFields[] = 'preferred_channel';
                }
            } elseif ($target instanceof Student) {
                if (array_key_exists('grade_level', $data)) {
                    $target->grade_level = $data['grade_level'] !== null && trim((string) $data['grade_level']) !== ''
                        ? trim((string) $data['grade_level'])
                        : $target->grade_level;
                    $changedFields[] = 'grade_level';
                }
                if (array_key_exists('birth_date', $data)) {
                    $target->birth_date = $data['birth_date'] ?: null;
                    $changedFields[] = 'birth_date';
                }
                if (array_key_exists('curriculum_id', $data)) {
                    $target->curriculum_id = $data['curriculum_id'] ?: null;
                    $changedFields[] = 'curriculum_id';
                }
            }

            $target->save();

            if ($target instanceof Teacher) {
                if (array_key_exists('subject_ids', $data) && is_array($data['subject_ids'])) {
                    $syncSubjects = [];
                    foreach (array_unique($data['subject_ids']) as $subjectId) {
                        $syncSubjects[$subjectId] = ['id' => (string) Str::uuid(), 'created_at' => now()];
                    }
                    $target->subjects()->sync($syncSubjects);
                    $changedFields[] = 'subject_ids';
                }
                if (array_key_exists('curriculum_ids', $data) && is_array($data['curriculum_ids'])) {
                    $syncCurricula = [];
                    foreach (array_unique($data['curriculum_ids']) as $curriculumId) {
                        $syncCurricula[$curriculumId] = ['id' => (string) Str::uuid(), 'created_at' => now()];
                    }
                    $target->curricula()->sync($syncCurricula);
                    $changedFields[] = 'curriculum_ids';
                }
            }

            $this->audit->log(
                action: 'admin.user.updated',
                actorType: 'admin',
                actorId: $actor->id,
                targetType: $guard->value,
                targetId: (string) $target->id,
                meta: ['guard' => $guard->value, 'fields' => array_values(array_unique($changedFields))],
                ip: $ip,
            );

            return $this->formatPlatformUser($guard, $target->fresh());
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPlatformUser(GuardType $guard, object $target): array
    {
        $base = [
            'id' => (string) $target->id,
            'guard' => $guard->value,
            'name' => (string) $target->name,
            'email_normalized' => $target->email_normalized,
            'phone_e164' => $target->phone_e164,
            'created_at' => $target->created_at?->toIso8601String(),
        ];

        if ($target instanceof Agent) {
            return $base + [
                'agent_code' => $target->agent_code,
                'display_code' => $target->agent_code,
                'approval_status' => $target->approval_status?->value,
                'payout_mode' => $target->payout_mode?->value,
                'expected_teachers_count' => $target->expected_teachers_count,
                'avatar_url' => $target->avatar_url,
                'cover_url' => $target->cover_url,
            ];
        }

        if ($target instanceof Teacher) {
            $target->loadMissing(['subjects:id,name_ar', 'curricula:id,name_ar']);

            return $base + [
                'teacher_code' => $target->teacher_code,
                'display_code' => $target->teacher_code,
                'approval_status' => $target->approval_status?->value,
                'gender' => $target->account_settings['gender'] ?? 'male',
                'specialty' => $target->specialty,
                'bio' => $target->bio,
                'years_of_experience' => $target->years_of_experience,
                'price_per_session' => $target->price_per_session !== null ? (float) $target->price_per_session : null,
                'instapay_handle' => $target->instapay_handle,
                'stages' => $target->stages ?? [],
                'teaching_languages' => $target->teaching_languages ?? [],
                'is_public_visible' => (bool) $target->is_public_visible,
                'subject_ids' => $target->subjects->pluck('id')->map(fn ($id): string => (string) $id)->values()->all(),
                'curriculum_ids' => $target->curricula->pluck('id')->map(fn ($id): string => (string) $id)->values()->all(),
                'avatar_url' => $target->avatar_url,
                'cover_url' => $target->cover_url,
            ];
        }

        if ($target instanceof ParentGuardian) {
            return $base + [
                'parent_code' => $target->parent_code,
                'display_code' => $target->parent_code,
                'preferred_channel' => $target->preferred_channel,
            ];
        }

        /** @var Student $target */
        return $base + [
            'student_code' => $target->student_code,
            'display_code' => $target->student_code,
            'grade_level' => $target->grade_level,
            'birth_date' => $target->birth_date?->toDateString(),
            'curriculum_id' => $target->curriculum_id ? (string) $target->curriculum_id : null,
        ];
    }

    public function suspend(Admin $admin, GuardType $guard, string $targetId, AccountActionDto $dto): void
    {
        if ($guard === GuardType::Admin && $targetId === $admin->id) {
            throw ValidationException::withMessages(['id' => 'Admins cannot suspend themselves.']);
        }

        $target = $this->identities->findByGuardAndId($guard, $targetId);
        if (! $target) {
            abort(404, 'Account not found.');
        }
        if ($target instanceof Admin) {
            $this->assertCanManageAdmin($admin, $target);
        }

        DB::transaction(function () use ($admin, $guard, $target, $dto): void {
            if ($target instanceof Agent || $target instanceof Teacher) {
                $target->approval_status = ApprovalStatus::Suspended;
            }
            if ($target instanceof Teacher) {
                $target->is_public_visible = false;
            }
            if ($target instanceof Admin) {
                $target->is_active = false;
            }

            $target->save();
            $target->tokens()->delete();

            event(new AccountModerated($admin->id, 'account.suspended', $guard->value, $target->id, ['reason' => $dto->reason]));
        });
    }

    public function activate(Admin $admin, GuardType $guard, string $targetId): void
    {
        $target = $this->identities->findByGuardAndId($guard, $targetId);
        if (! $target) {
            abort(404, 'Account not found.');
        }
        if ($target instanceof Admin) {
            $this->assertCanManageAdmin($admin, $target);
        }

        DB::transaction(function () use ($admin, $guard, $target): void {
            if ($target instanceof Agent || $target instanceof Teacher) {
                $target->approval_status = ApprovalStatus::Active;
            }
            if ($target instanceof Teacher) {
                $target->is_public_visible = true;
            }
            if ($target instanceof Admin) {
                $target->is_active = true;
            }

            $target->save();

            event(new AccountModerated($admin->id, 'account.activated', $guard->value, $target->id));
        });
    }

    public function softDelete(Admin $admin, GuardType $guard, string $targetId, AccountActionDto $dto): void
    {
        if ($guard === GuardType::Admin && $targetId === $admin->id) {
            throw ValidationException::withMessages(['id' => 'Admins cannot self-delete their active account.']);
        }

        $target = $this->identities->findByGuardAndId($guard, $targetId);
        if (! $target) {
            abort(404, 'Account not found.');
        }
        if ($target instanceof Admin) {
            $this->assertCanManageAdmin($admin, $target);
        }

        DB::transaction(function () use ($admin, $guard, $target, $dto): void {
            if ($target instanceof Teacher) {
                $target->is_public_visible = false;
            }

            $target->deleted_by = $admin->id;
            $target->delete_reason = $dto->reason;
            $target->save();
            $target->tokens()->delete();
            $target->delete();

            event(new AccountModerated($admin->id, 'account.soft_deleted', $guard->value, $target->id, ['reason' => $dto->reason]));
        });
    }

    public function resetPassword(Admin $admin, GuardType $guard, string $targetId, string $newPassword): void
    {
        $target = $this->identities->findByGuardAndId($guard, $targetId);
        if (! $target) {
            abort(404, 'Account not found.');
        }
        if ($target instanceof Admin) {
            $this->assertCanManageAdmin($admin, $target);
        }

        DB::transaction(function () use ($admin, $guard, $target, $newPassword): void {
            $target->password_hash = Hash::make($newPassword);
            if ($target instanceof Student) {
                $target->must_change_password = true;
            }
            $target->save();
            $target->tokens()->delete();

            event(new AccountModerated($admin->id, 'account.password_reset_by_admin', $guard->value, $target->id));
        });
    }

    public function resetAdminPassword(Admin $actor, string $targetId, string $newPassword, ?string $ip = null): void
    {
        if ($actor->id === $targetId) {
            throw ValidationException::withMessages([
                'id' => 'Admins cannot reset their own password from this endpoint.',
            ]);
        }

        $target = Admin::query()->whereNull('deleted_at')->find($targetId);
        if (! $target) {
            abort(404, 'Admin not found.');
        }

        $this->assertCanManageAdmin($actor, $target);

        DB::transaction(function () use ($actor, $target, $newPassword, $ip): void {
            $target->password_hash = Hash::make($newPassword);
            $target->save();
            $target->tokens()->delete();

            $this->audit->log(
                action: 'admin.password_reset_by_admin',
                actorType: 'admin',
                actorId: $actor->id,
                targetType: 'admin',
                targetId: $target->id,
                meta: [
                    'actor_id' => $actor->id,
                    'target_id' => $target->id,
                    'actor_role' => $this->resolveAdminRoleName($actor),
                    'target_role' => $this->resolveAdminRoleName($target),
                ],
                ip: $ip,
            );
        });
    }

    private function assertCanManageAdmin(Admin $actor, Admin $target): void
    {
        if ($this->resolveAdminRoleRank($actor) <= $this->resolveAdminRoleRank($target)) {
            abort(403, 'Insufficient role hierarchy to manage this admin.');
        }
    }

    private function resolveAdminRoleName(Admin $admin): string
    {
        $roles = $admin->getRoleNames();
        if ($roles->isNotEmpty()) {
            return (string) $roles->first();
        }

        return (string) ($admin->rbac_role ?? 'support_agent');
    }

    private function resolveAdminRoleRank(Admin $admin): int
    {
        $roleNames = $admin->getRoleNames();
        if ($roleNames->isEmpty() && ! empty($admin->rbac_role)) {
            $roleNames = collect([(string) $admin->rbac_role]);
        }

        $highest = 0;
        foreach ($roleNames as $roleName) {
            $rank = match ((string) $roleName) {
                'super_admin' => 3,
                'operations_manager', 'moderator' => 2,
                'support_agent', 'support' => 1,
                default => 0,
            };
            if ($rank > $highest) {
                $highest = $rank;
            }
        }

        return $highest;
    }
}
