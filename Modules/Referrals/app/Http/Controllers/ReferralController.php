<?php

declare(strict_types=1);

namespace Modules\Referrals\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Http\Controllers\BaseApiController;

class ReferralController extends BaseApiController
{
    public function __construct(
        private readonly CodeGeneratorContract $codes,
    ) {}

    public function validateCode(string $code): JsonResponse
    {
        $resolved = $this->codes->validateReferralCode($code);
        if (! $resolved) {
            return $this->error('Invalid or inactive referral code.', 404);
        }

        return $this->ok([
            'valid' => true,
            'type' => $resolved['type'],
            'code' => $resolved['code'],
            'name' => $resolved['name'],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $baseUrl = rtrim((string) config('makan.frontend_url'), '/');

        if ($user instanceof Agent) {
            return $this->ok([
                'role' => 'agent',
                'code' => $user->agent_code,
                'approval_status' => $user->approval_status->value,
                'referral_slug' => $user->referral_slug,
                'referral_link' => $user->agent_code ? $baseUrl.'/teacher/register?ref='.$user->agent_code : null,
                'teachers_count' => $user->teachers()->count(),
            ]);
        }

        if ($user instanceof Teacher) {
            return $this->ok([
                'role' => 'teacher',
                'code' => $user->teacher_code,
                'approval_status' => $user->approval_status->value,
                'referral_link' => $baseUrl.'/student/register?ref='.$user->teacher_code,
                'students_count' => $user->originatedStudents()->count(),
            ]);
        }

        return $this->error('Referral codes apply to agents and teachers.', 403);
    }
}
