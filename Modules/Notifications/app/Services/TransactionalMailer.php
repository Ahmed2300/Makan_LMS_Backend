<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use Illuminate\Support\Facades\Mail;
use Modules\Auth\Models\Admin;
use Modules\Notifications\Mail\AccountApprovedMail;
use Modules\Notifications\Mail\AccountRejectedMail;
use Modules\Notifications\Mail\ResetPasswordMail;
use Modules\Notifications\Mail\SecurityAlertMail;
use Modules\Notifications\Mail\VerifyEmailMail;
use Modules\Shared\Contracts\TransactionalMailerContract;

class TransactionalMailer implements TransactionalMailerContract
{
    public function sendVerification(string $email, string $name, string $roleLabelAr, string $url): void
    {
        Mail::to($email)->queue(new VerifyEmailMail($name, $url, $roleLabelAr));
    }

    public function sendAccountApproved(string $email, string $name, string $displayCode, ?string $referralUrl = null): void
    {
        Mail::to($email)->queue(new AccountApprovedMail($name, $displayCode, $referralUrl));
    }

    public function sendAccountRejected(string $email, string $name, string $reason): void
    {
        Mail::to($email)->queue(new AccountRejectedMail($name, $reason));
    }

    public function sendPasswordReset(string $email, string $name, string $resetUrl): void
    {
        Mail::to($email)->queue(new ResetPasswordMail($name, $resetUrl));
    }

    public function sendSecurityAlert(string $alertType, string $details, ?string $ipAddress = null): void
    {
        $adminEmails = Admin::query()
            ->where('is_active', true)
            ->pluck('email_normalized')
            ->filter()
            ->all();

        if ($adminEmails === []) {
            return;
        }

        Mail::to($adminEmails)->queue(new SecurityAlertMail($alertType, $details, $ipAddress));
    }
}
