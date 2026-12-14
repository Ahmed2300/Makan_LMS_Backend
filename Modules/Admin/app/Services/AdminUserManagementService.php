<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Admin\DTOs\AccountActionDto;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Contracts\IdentityLookupContract;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\AccountModerated;

class AdminUserManagementService
{
    public function __construct(
        private readonly IdentityLookupContract $identities,
    ) {}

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
}
