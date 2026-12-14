<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Agent;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Enums\PayoutMode;
use Modules\Shared\Events\AccountRegistered;

class AgentAuthService extends AbstractGuardAuthService
{
    public function guardType(): GuardType
    {
        return GuardType::Agent;
    }

    public function register(array $data, ?string $ip = null): array
    {
        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            $data['email'],
            $data['phone'],
            GuardType::Agent,
            $ip
        );

        $agent = DB::transaction(function () use ($data, $normalized, $ip): Agent {
            $agent = Agent::query()->create([
                'name' => $data['name'],
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make($data['password']),
                'payout_mode' => PayoutMode::from($data['payout_mode'] ?? PayoutMode::DirectToTeachers->value),
                'expected_teachers_count' => $data['expected_teachers_count'] ?? null,
                'approval_status' => ApprovalStatus::PendingApproval,
                'account_settings' => $data['account_settings'] ?? [],
                'consent_at' => now(),
            ]);

            event(new AccountRegistered(
                guard: 'agent',
                userId: $agent->id,
                email: $agent->email_normalized,
                name: $agent->name,
                roleLabelAr: 'وكيل / أكاديمية',
                requiresApproval: true,
                ip: $ip,
            ));

            return $agent;
        });

        return [
            'id' => $agent->id,
            'approval_status' => $agent->approval_status->value,
            'message' => 'Account pending admin verification phone call.',
        ];
    }

    protected function validateBeforeLogin(Authenticatable $user): void
    {
        if (! $user instanceof Agent) {
            return;
        }

        if ($user->approval_status === ApprovalStatus::PendingApproval) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Account is pending admin verification phone call.',
                'approval_status' => ApprovalStatus::PendingApproval->value,
            ], 403));
        }

        if (in_array($user->approval_status, [ApprovalStatus::Rejected, ApprovalStatus::Suspended], true)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Account is rejected or suspended.',
            ], 403));
        }
    }
}
