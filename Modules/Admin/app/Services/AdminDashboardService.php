<?php

declare(strict_types=1);

namespace Modules\Admin\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Repositories\Contracts\AuditLogRepositoryInterface;
use Modules\Shared\Enums\ApprovalStatus;

class AdminDashboardService
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $auditRepo,
    ) {}

    public function stats(): array
    {
        return [
            'students_count' => DB::table('students')->whereNull('deleted_at')->count(),
            'teachers_count' => DB::table('teachers')->whereNull('deleted_at')->count(),
            'parents_count' => DB::table('parents')->whereNull('deleted_at')->count(),
            'agents_count' => DB::table('agents')->whereNull('deleted_at')->count(),
            'pending_approvals_count' => DB::table('approval_requests')
                ->where('status', ApprovalStatus::PendingApproval->value)
                ->count(),
        ];
    }

    public function auditLogs(): LengthAwarePaginator
    {
        return $this->auditRepo->paginateLatest();
    }
}
