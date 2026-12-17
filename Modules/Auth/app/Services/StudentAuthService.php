<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Events\AccountRegistered;

class StudentAuthService extends AbstractGuardAuthService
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
        return GuardType::Student;
    }

    public function register(array $data, ?string $ip = null): array
    {
        $birthDate = filled($data['birth_date'] ?? null) ? (string) $data['birth_date'] : null;
        if ($birthDate !== null && Carbon::parse($birthDate)->age < 16) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'error_code' => 'UNDER_16_REQUIRES_PARENT',
                'message' => 'Students under 16 years old must be registered by a parent.',
            ], 422));
        }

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
        }

        $student = DB::transaction(function () use ($data, $normalized, $originTeacher, $ip, $birthDate): Student {
            $studentCode = $originTeacher
                ? $this->codes->nextCode('student:teacher:'.$originTeacher->id, $originTeacher->teacher_code.'-S', 4)
                : $this->codes->nextCode('student:direct', 'STD-', 4);

            $student = Student::query()->create([
                'student_code' => $studentCode,
                'origin_teacher_id' => $originTeacher?->id,
                'curriculum_id' => $data['curriculum_id'] ?? null,
                'name' => $data['name'],
                'grade_level' => $data['grade_level'],
                'birth_date' => $birthDate,
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make($data['password']),
                'must_change_password' => false,
                'account_settings' => $data['account_settings'] ?? [],
                'consent_at' => now(),
            ]);

            event(new AccountRegistered(
                guard: 'student',
                userId: $student->id,
                email: $student->email_normalized,
                name: $student->name,
                roleLabelAr: 'طالب',
                requiresApproval: false,
                meta: ['student_code' => $studentCode],
                ip: $ip,
            ));

            return $student;
        });

        return [
            'student' => $student,
            'tokens' => $this->issueUserTokens($student),
        ];
    }
}
