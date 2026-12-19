<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Enums\LinkStatus;
use Modules\Shared\Events\AccountRegistered;
use Modules\StudentsAndParents\Models\ParentStudentLink;

class ParentAuthService extends AbstractGuardAuthService
{
    public function __construct(
        GuardIdentityRepositoryInterface $identities,
        IdentityUniquenessService $a03Guard,
        private readonly CodeGeneratorContract $codes,
    ) {
        parent::__construct($identities, $a03Guard);
    }

    public function guardType(): GuardType
    {
        return GuardType::Parent;
    }

    public function register(array $data, ?string $ip = null): array
    {
        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            $data['email'],
            $data['phone'],
            GuardType::Parent,
            $ip
        );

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
        }

        $parent = DB::transaction(function () use ($data, $normalized, $originTeacher, $ip): ParentGuardian {
            $parentCode = $this->codes->nextCode('parent', 'PAR-', 4);
            $accountSettings = is_array($data['account_settings'] ?? null) ? $data['account_settings'] : [];
            if ($originTeacher !== null) {
                $accountSettings['origin_teacher_id'] = (string) $originTeacher->id;
                $accountSettings['origin_teacher_code'] = (string) $originTeacher->teacher_code;
            }

            $parent = ParentGuardian::query()->create([
                'parent_code' => $parentCode,
                'name' => $data['name'],
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make($data['password']),
                'preferred_channel' => $data['preferred_channel'] ?? 'whatsapp',
                'account_settings' => $accountSettings,
                'consent_at' => now(),
            ]);

            if (! empty($data['student_code'])) {
                $student = Student::query()
                    ->where('student_code', strtoupper(trim((string) $data['student_code'])))
                    ->first();

                if (! $student) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'message' => 'Student code not found.',
                    ], 404));
                }

                ParentStudentLink::query()->create([
                    'parent_id' => $parent->id,
                    'student_id' => $student->id,
                    'status' => LinkStatus::Active,
                    'linked_at' => now(),
                ]);
            }

            event(new AccountRegistered(
                guard: 'parent',
                userId: $parent->id,
                email: $parent->email_normalized,
                name: $parent->name,
                roleLabelAr: 'ولي أمر',
                requiresApproval: false,
                meta: ['parent_code' => $parentCode],
                ip: $ip,
            ));

            return $parent;
        });

        return [
            'parent' => $parent,
            'tokens' => $this->issueUserTokens($parent),
        ];
    }
}
