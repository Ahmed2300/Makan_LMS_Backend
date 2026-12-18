<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        foreach ($guards as $g) {
            $rows = DB::table($g->table())
                ->whereNull('deleted_at')
                ->when($status && in_array($g, [GuardType::Agent, GuardType::Teacher], true), fn ($q) => $q->where('approval_status', $status))
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(function ($row) use ($g) {
                    unset($row->password_hash, $row->two_factor_secret);
                    $row->guard = $g->value;

                    return $row;
                })
                ->all();
            $results = array_merge($results, $rows);
        }

        return $results;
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
