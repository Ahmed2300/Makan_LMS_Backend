<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Notifications\Models\InAppNotification;
use Modules\Notifications\Services\InAppNotificationService;
use Modules\Notifications\Services\MessagingService;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Http\Controllers\BaseApiController;

class RealtimePulseController extends BaseApiController
{
    public function __construct(
        private readonly InAppNotificationService $notifications,
        private readonly MessagingService $messaging,
    ) {}

    public function pulse(Request $request): JsonResponse
    {
        $user = $request->user();
        $guard = method_exists($user, 'guardName') ? $user->guardName() : 'user';
        $userId = (string) $user->getAuthIdentifier();
        $since = $request->query('since');

        $unreadNotifications = $this->notifications->unreadCount($guard, $userId);
        $unreadMessages = $this->messaging->unreadMessagesCount($guard, $userId);

        $latestNotifications = InAppNotification::query()
            ->where('recipient_guard', $guard)
            ->where('recipient_id', $userId)
            ->when(is_string($since) && $since !== '', fn ($q) => $q->where('created_at', '>', $since))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (InAppNotification $n): array => [
                'id' => $n->id,
                'category' => $n->category,
                'icon_type' => $n->icon_type,
                'title' => $n->title,
                'body' => $n->body,
                'cta_label' => $n->cta_label,
                'cta_href' => $n->cta_href,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $pendingApprovalsCount = null;
        if ($guard === 'admin') {
            $pendingApprovalsCount = Agent::query()
                ->where('approval_status', ApprovalStatus::PendingApproval)
                ->count()
                + Teacher::query()
                    ->where('approval_status', ApprovalStatus::PendingApproval)
                    ->count();
        }

        return $this->ok([
            'server_time' => now()->toIso8601String(),
            'guard' => $guard,
            'unread_notifications_count' => $unreadNotifications,
            'unread_messages_count' => $unreadMessages,
            'pending_approvals_count' => $pendingApprovalsCount,
            'new_notifications' => $latestNotifications,
        ]);
    }
}
