<?php

declare(strict_types=1);

namespace Modules\Admin\Listeners;

use Illuminate\Events\Dispatcher;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Events\A03DuplicateAttempted;
use Modules\Shared\Events\AccountLockoutTriggered;
use Modules\Shared\Events\AccountModerated;
use Modules\Shared\Events\AccountRegistered;
use Modules\Shared\Events\Admin2FAVerified;
use Modules\Shared\Events\ApprovalDecided;
use Modules\Shared\Events\PlatformSettingUpdated;

class WriteAuditLogOnSystemEvent
{
    public function __construct(
        private readonly AuditLoggerContract $audit,
    ) {}

    public function handleRegistered(AccountRegistered $e): void
    {
        $this->audit->log("auth.register.{$e->guard}", $e->guard, $e->userId, $e->guard, $e->userId, $e->meta, $e->ip);
    }

    public function handleA03(A03DuplicateAttempted $e): void
    {
        $this->audit->log('auth.a03_duplicate_attempt', $e->attemptedGuard, null, null, null, [
            'email_normalized' => $e->emailNormalized,
            'phone_e164' => $e->phoneE164,
        ], $e->ip);
    }

    public function handleLockout(AccountLockoutTriggered $e): void
    {
        $this->audit->log('auth.lockout_triggered', $e->guard, null, null, null, ['identifier' => $e->identifier], $e->ip);
    }

    public function handleApproval(ApprovalDecided $e): void
    {
        $verb = $e->approved ? 'approved' : 'rejected';
        $this->audit->log("{$e->targetType}.{$verb}", 'admin', $e->adminId, $e->targetType, $e->targetId, $e->meta);
    }

    public function handleModeration(AccountModerated $e): void
    {
        $this->audit->log($e->action, 'admin', $e->adminId, $e->guard, $e->targetId, $e->meta);
    }

    public function handleSettingUpdated(PlatformSettingUpdated $e): void
    {
        $this->audit->log('platform_settings.updated', 'admin', $e->adminId, 'platform_settings', null, [
            'key' => $e->key,
            'old' => $e->oldValue,
            'new' => $e->newValue,
        ]);
    }

    public function handleAdmin2FA(Admin2FAVerified $e): void
    {
        $this->audit->log('auth.admin.login_2fa_verified', 'admin', $e->adminId, 'admin', $e->adminId, [], $e->ip);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            AccountRegistered::class => 'handleRegistered',
            A03DuplicateAttempted::class => 'handleA03',
            AccountLockoutTriggered::class => 'handleLockout',
            ApprovalDecided::class => 'handleApproval',
            AccountModerated::class => 'handleModeration',
            PlatformSettingUpdated::class => 'handleSettingUpdated',
            Admin2FAVerified::class => 'handleAdmin2FA',
        ];
    }
}
