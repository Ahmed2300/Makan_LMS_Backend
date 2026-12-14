<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Events\Dispatcher;
use Modules\Shared\Contracts\TransactionalMailerContract;
use Modules\Shared\Events\A03DuplicateAttempted;
use Modules\Shared\Events\AccountLockoutTriggered;
use Modules\Shared\Events\AccountRegistered;
use Modules\Shared\Events\ApprovalDecided;

class SendTransactionalEmailOnEvent
{
    public function __construct(
        private readonly TransactionalMailerContract $mailer,
    ) {}

    public function handleRegistered(AccountRegistered $e): void
    {
        if (! $e->email || ! $e->requiresApproval) {
            return;
        }

        $url = rtrim((string) config('makan.frontend_url'), '/')."/verify-email?guard={$e->guard}&id={$e->userId}";
        $this->mailer->sendVerification($e->email, $e->name, $e->roleLabelAr, $url);
    }

    public function handleApproval(ApprovalDecided $e): void
    {
        if ($e->approved) {
            $this->mailer->sendAccountApproved($e->email, $e->name, (string) $e->displayCode, $e->referralUrl);

            return;
        }

        $this->mailer->sendAccountRejected($e->email, $e->name, (string) $e->reason);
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
            A03DuplicateAttempted::class => 'handleA03',
            AccountLockoutTriggered::class => 'handleLockout',
        ];
    }
}
