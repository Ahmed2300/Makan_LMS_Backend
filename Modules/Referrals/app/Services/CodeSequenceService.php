<?php

declare(strict_types=1);

namespace Modules\Referrals\Services;

use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Referrals\Repositories\Contracts\CodeSequenceRepositoryInterface;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Enums\ApprovalStatus;

class CodeSequenceService implements CodeGeneratorContract
{
    public function __construct(
        private readonly CodeSequenceRepositoryInterface $sequences,
    ) {}

    public function nextCode(string $scopeKey, string $prefix, int $minPadding = 4): string
    {
        $sequence = $this->sequences->lockAndIncrement($scopeKey, $prefix, $minPadding);

        return $this->formatCode($sequence->prefix, $sequence->last_value, $sequence->min_padding);
    }

    public function formatCode(string $prefix, int $value, int $minPadding = 4): string
    {
        $number = str_pad((string) $value, $minPadding, '0', STR_PAD_LEFT);

        return $prefix.$number;
    }

    public function validateReferralCode(string $code): ?array
    {
        $normalized = strtoupper(trim($code));
        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^AG-?(\d+)$/', $normalized, $m)) {
            $normalized = 'AG-'.$m[1];
        }

        $agent = Agent::query()
            ->where(function ($q) use ($normalized, $code) {
                $q->where('agent_code', $normalized)
                    ->orWhere('referral_slug', strtolower(trim($code)));
            })
            ->where('approval_status', ApprovalStatus::Active->value)
            ->first();

        if ($agent) {
            return [
                'type' => 'agent',
                'code' => (string) $agent->agent_code,
                'owner_id' => $agent->id,
                'name' => $agent->name,
            ];
        }

        $teacher = Teacher::query()
            ->where('teacher_code', $normalized)
            ->first();

        if ($teacher) {
            return [
                'type' => 'teacher',
                'code' => (string) $teacher->teacher_code,
                'owner_id' => $teacher->id,
                'name' => $teacher->name,
            ];
        }

        return null;
    }
}
