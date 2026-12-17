<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Repositories\Contracts\ApprovalRepositoryInterface;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\PayoutMode;
use Modules\Shared\Events\AccountModerated;
use Modules\Shared\Events\ApprovalDecided;

class AdminApprovalService
{
    public function __construct(
        private readonly ApprovalRepositoryInterface $approvals,
        private readonly CodeGeneratorContract $codes,
    ) {}

    public function listPending(?string $type = null): LengthAwarePaginator
    {
        return $this->approvals->paginatePending($type);
    }

    public function approveAgent(Admin $admin, string $agentId, PayoutMode $payoutMode): Agent
    {
        $agent = Agent::query()->findOrFail($agentId);

        return DB::transaction(function () use ($admin, $agent, $payoutMode): Agent {
            if (! $agent->agent_code) {
                $agent->agent_code = $this->codes->nextCode('agent', 'AG-');
            }
            if (! $agent->referral_slug) {
                $agent->referral_slug = strtolower((string) $agent->agent_code);
            }

            $agent->payout_mode = $payoutMode;
            $agent->approval_status = ApprovalStatus::Active;
            $agent->save();

            if ($req = $this->approvals->findLatestForTarget('agent', $agent->id)) {
                $req->update([
                    'status' => ApprovalStatus::Active,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ]);
            }

            $referralUrl = rtrim((string) config('makan.frontend_url'), '/').'/teacher/register?ref='.$agent->agent_code;

            event(new ApprovalDecided(
                adminId: $admin->id,
                targetType: 'agent',
                targetId: $agent->id,
                approved: true,
                email: $agent->email_normalized,
                name: $agent->name,
                displayCode: (string) $agent->agent_code,
                referralUrl: $referralUrl,
                meta: ['agent_code' => $agent->agent_code, 'payout_mode' => $payoutMode->value],
            ));

            return $agent->fresh();
        });
    }

    public function rejectAgent(Admin $admin, string $agentId, string $reason): Agent
    {
        $agent = Agent::query()->findOrFail($agentId);

        DB::transaction(function () use ($admin, $agent, $reason): void {
            $agent->approval_status = ApprovalStatus::Rejected;
            $agent->save();

            if ($req = $this->approvals->findLatestForTarget('agent', $agent->id)) {
                $req->update([
                    'status' => ApprovalStatus::Rejected,
                    'reviewed_by' => $admin->id,
                    'reason' => $reason,
                    'reviewed_at' => now(),
                ]);
            }

            event(new ApprovalDecided(
                adminId: $admin->id,
                targetType: 'agent',
                targetId: $agent->id,
                approved: false,
                email: $agent->email_normalized,
                name: $agent->name,
                reason: $reason,
                meta: ['reason' => $reason],
            ));
        });

        return $agent->fresh();
    }

    public function approveTeacher(Admin $admin, string $teacherId): Teacher
    {
        $teacher = Teacher::query()->findOrFail($teacherId);

        return DB::transaction(function () use ($admin, $teacher): Teacher {
            $teacher->approval_status = ApprovalStatus::Active;
            $teacher->is_public_visible = true;
            $teacher->save();

            if ($req = $this->approvals->findLatestForTarget('teacher', $teacher->id)) {
                $req->update([
                    'status' => ApprovalStatus::Active,
                    'reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ]);
            }

            $referralUrl = rtrim((string) config('makan.frontend_url'), '/').'/student/register?ref='.$teacher->teacher_code;

            event(new ApprovalDecided(
                adminId: $admin->id,
                targetType: 'teacher',
                targetId: $teacher->id,
                approved: true,
                email: $teacher->email_normalized,
                name: $teacher->name,
                displayCode: (string) $teacher->teacher_code,
                referralUrl: $referralUrl,
                meta: ['teacher_code' => $teacher->teacher_code],
            ));

            return $teacher->fresh();
        });
    }

    public function rejectTeacher(Admin $admin, string $teacherId, string $reason): Teacher
    {
        $teacher = Teacher::query()->findOrFail($teacherId);

        DB::transaction(function () use ($admin, $teacher, $reason): void {
            $teacher->approval_status = ApprovalStatus::Rejected;
            $teacher->is_public_visible = false;
            $teacher->save();

            if ($req = $this->approvals->findLatestForTarget('teacher', $teacher->id)) {
                $req->update([
                    'status' => ApprovalStatus::Rejected,
                    'reviewed_by' => $admin->id,
                    'reason' => $reason,
                    'reviewed_at' => now(),
                ]);
            }

            event(new ApprovalDecided(
                adminId: $admin->id,
                targetType: 'teacher',
                targetId: $teacher->id,
                approved: false,
                email: $teacher->email_normalized,
                name: $teacher->name,
                reason: $reason,
                meta: ['reason' => $reason],
            ));
        });

        return $teacher->fresh();
    }

    public function setTeacherVisibility(Admin $admin, string $teacherId, bool $isVisible): Teacher
    {
        $teacher = Teacher::query()->findOrFail($teacherId);
        $teacher->is_public_visible = $isVisible;
        $teacher->save();

        event(new AccountModerated(
            adminId: $admin->id,
            action: 'teacher.visibility_updated',
            guard: 'teacher',
            targetId: $teacher->id,
            meta: ['is_public_visible' => $isVisible],
        ));

        return $teacher->fresh();
    }
}
