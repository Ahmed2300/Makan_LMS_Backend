<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Events\Dispatcher;
use Modules\Auth\Models\Admin;
use Modules\Notifications\Services\InAppNotificationService;
use Modules\Shared\Contracts\TransactionalMailerContract;
use Modules\Shared\Events\A03DuplicateAttempted;
use Modules\Shared\Events\AccountLockoutTriggered;
use Modules\Shared\Events\AccountModerated;
use Modules\Shared\Events\AccountRegistered;
use Modules\Shared\Events\ApprovalDecided;

class SendTransactionalEmailOnEvent
{
    public function __construct(
        private readonly TransactionalMailerContract $mailer,
        private readonly InAppNotificationService $inApp,
    ) {}

    public function handleRegistered(AccountRegistered $e): void
    {
        if ($e->requiresApproval) {
            $adminIds = Admin::query()->where('is_active', true)->pluck('id');
            foreach ($adminIds as $adminId) {
                $this->inApp->notify(
                    recipientGuard: 'admin',
                    recipientId: (string) $adminId,
                    category: 'approvals',
                    iconType: 'link',
                    title: "طلب تسجيل {$e->roleLabelAr} جديد",
                    body: "تقدّم {$e->name} بطلب انضمام كـ {$e->roleLabelAr} وهو بانتظار المراجعة.",
                    ctaLabel: 'مراجعة الطلب',
                    ctaHref: '/admin/approvals',
                    meta: ['guard' => $e->guard, 'user_id' => $e->userId],
                );
            }
        }

        if ($e->guard === 'student' && isset($e->meta['parent_id'])) {
            $this->inApp->notify(
                recipientGuard: 'parent',
                recipientId: (string) $e->meta['parent_id'],
                category: 'account',
                iconType: 'success',
                title: "تم إنشاء حساب الطالب {$e->name}",
                body: 'تم إنشاء حساب الطالب وربطه بحسابك بنجاح.',
                ctaLabel: 'عرض لوحة ولي الأمر',
                ctaHref: '/parent/dashboard',
                meta: ['student_id' => $e->userId],
            );
        }

        if (! $e->email || ! $e->requiresApproval) {
            return;
        }

        $url = rtrim((string) config('makan.frontend_url'), '/')."/verify-email?guard={$e->guard}&id={$e->userId}";
        $this->mailer->sendVerification($e->email, $e->name, $e->roleLabelAr, $url);
    }

    public function handleApproval(ApprovalDecided $e): void
    {
        $ctaHref = $e->targetType === 'agent' ? '/agent/dashboard' : '/teacher/dashboard';

        if ($e->approved) {
            $this->inApp->notify(
                recipientGuard: $e->targetType,
                recipientId: $e->targetId,
                category: 'approvals',
                iconType: 'success',
                title: 'تم اعتماد وتفعيل حسابك بنجاح',
                body: $e->displayCode
                    ? "تم تفعيل حسابك في منصة مكان وإصدار كودك المعتمد ({$e->displayCode})."
                    : 'تم تفعيل حسابك في منصة مكان بنجاح.',
                ctaLabel: 'فتح لوحة التحكم',
                ctaHref: $ctaHref,
                meta: ['display_code' => $e->displayCode],
            );

            $this->mailer->sendAccountApproved($e->email, $e->name, (string) $e->displayCode, $e->referralUrl);

            return;
        }

        $this->inApp->notify(
            recipientGuard: $e->targetType,
            recipientId: $e->targetId,
            category: 'approvals',
            iconType: 'warning',
            title: 'تم تحديث حالة طلب الاعتماد',
            body: $e->reason ? "لم يتم اعتماد الطلب: {$e->reason}" : 'يرجى مراجعة بيانات الطلب والتواصل مع الإدارة.',
            ctaLabel: null,
            ctaHref: null,
        );

        $this->mailer->sendAccountRejected($e->email, $e->name, (string) $e->reason);
    }

    public function handleModerated(AccountModerated $e): void
    {
        if (! in_array($e->guard, ['agent', 'teacher', 'student', 'parent', 'admin'], true)) {
            return;
        }

        $title = match ($e->action) {
            'account.activated' => 'تم إعادة تفعيل حسابك',
            'account.password_reset_by_admin' => 'تم تحديث كلمة المرور عبر الإدارة',
            default => 'تحديث أمني على حسابك',
        };

        $this->inApp->notify(
            recipientGuard: $e->guard,
            recipientId: $e->targetId,
            category: 'account',
            iconType: 'security',
            title: $title,
            body: 'تم تنفيذ إجراء إداري على حسابك من قِبل إدارة منصة مكان.',
        );
    }

    public function handleA03(A03DuplicateAttempted $e): void
    {
        $this->mailer->sendSecurityAlert(
            'A-03 Duplicate Role / Identity Attempt',
            "Attempted {$e->attemptedGuard} registration with existing email/phone.",
            $e->ip
        );
    }

    public function handleLockout(AccountLockoutTriggered $e): void
    {
        $this->mailer->sendSecurityAlert(
            "Account Lockout ({$e->guard})",
            "Locked out after {$e->maxAttempts} failed attempts for identifier: {$e->identifier}",
            $e->ip
        );
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            AccountRegistered::class => 'handleRegistered',
            ApprovalDecided::class => 'handleApproval',
            AccountModerated::class => 'handleModerated',
            A03DuplicateAttempted::class => 'handleA03',
            AccountLockoutTriggered::class => 'handleLockout',
        ];
    }
}
