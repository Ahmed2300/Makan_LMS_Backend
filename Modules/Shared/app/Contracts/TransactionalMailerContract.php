<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

interface TransactionalMailerContract
{
    public function sendVerification(string $email, string $name, string $roleLabelAr, string $url): void;

    public function sendAccountApproved(string $email, string $name, string $displayCode, ?string $referralUrl = null): void;

    public function sendAccountRejected(string $email, string $name, string $reason): void;

    public function sendPasswordReset(string $email, string $name, string $resetUrl): void;

    public function sendSecurityAlert(string $alertType, string $details, ?string $ipAddress = null): void;
}
