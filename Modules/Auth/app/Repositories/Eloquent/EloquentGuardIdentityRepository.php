<?php

declare(strict_types=1);

namespace Modules\Auth\Repositories\Eloquent;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Support\IdentityNormalizer;

class EloquentGuardIdentityRepository implements GuardIdentityRepositoryInterface
{
    public function existsEmailOrPhoneAnywhere(
        ?string $emailNormalized,
        ?string $phoneE164,
        ?GuardType $ignoreGuard = null,
        ?string $ignoreId = null,
    ): bool {
        if ($emailNormalized === null && $phoneE164 === null) {
            return false;
        }

        foreach (GuardType::cases() as $guard) {
            $query = DB::table($guard->table());

            if ($ignoreGuard === $guard && $ignoreId !== null) {
                $query->where('id', '!=', $ignoreId);
            }

            $query->where(function ($q) use ($emailNormalized, $phoneE164) {
                if ($emailNormalized !== null) {
                    $q->orWhere('email_normalized', $emailNormalized);
                }
                if ($phoneE164 !== null) {
                    $q->orWhere('phone_e164', $phoneE164);
                }
            });

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    public function findByGuardAndId(GuardType $guard, string $id): ?Authenticatable
    {
        return $this->modelClass($guard)::query()->find($id);
    }

    public function findByIdentifier(GuardType $guard, string $identifier): ?Authenticatable
    {
        $model = $this->modelClass($guard);

        if ($guard === GuardType::Student && ! str_contains($identifier, '@') && ! preg_match('/^\+?\d{8,15}$/', $identifier)) {
            return $model::query()->where('student_code', strtoupper(trim($identifier)))->first();
        }

        if (str_contains($identifier, '@')) {
            $email = IdentityNormalizer::normalizeEmail($identifier);

            return $model::query()->where('email_normalized', $email)->first();
        }

        $phone = IdentityNormalizer::normalizePhoneE164($identifier);

        return $model::query()->where('phone_e164', $phone)->first();
    }

    /**
     * @return class-string<Authenticatable>
     */
    private function modelClass(GuardType $guard): string
    {
        return match ($guard) {
            GuardType::Agent => Agent::class,
            GuardType::Teacher => Teacher::class,
            GuardType::Student => Student::class,
            GuardType::Parent => ParentGuardian::class,
            GuardType::Admin => Admin::class,
        };
    }
}
