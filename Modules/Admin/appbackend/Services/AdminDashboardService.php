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
        $row = DB::selectOne(
            'SELECT
                (SELECT COUNT(*) FROM students WHERE deleted_at IS NULL) AS students_count,
                (SELECT COUNT(*) FROM teachers WHERE deleted_at IS NULL) AS teachers_count,
                (SELECT COUNT(*) FROM parents WHERE deleted_at IS NULL) AS parents_count,
                (SELECT COUNT(*) FROM agents WHERE deleted_at IS NULL) AS agents_count,
                (SELECT COUNT(*) FROM approval_requests WHERE status = ?) AS pending_approvals_count',
            [ApprovalStatus::PendingApproval->value]
        );

        return [
            'students_count' => (int) $row->students_count,
            'teachers_count' => (int) $row->teachers_count,
            'parents_count' => (int) $row->parents_count,
            'agents_count' => (int) $row->agents_count,
            'pending_approvals_count' => (int) $row->pending_approvals_count,
        ];
    }

    public function auditLogs(): LengthAwarePaginator
    {
        return $this->auditRepo->paginateLatest();
    }
}
