<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use Illuminate\Support\Collection;
use Modules\Notifications\Events\NotificationCreated;
use Modules\Notifications\Models\InAppNotification;
use Throwable;

class InAppNotificationService
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function notify(
        string $recipientGuard,
        string $recipientId,
        string $category,
        string $iconType,
        string $title,
        string $body,
        ?string $ctaLabel = null,
        ?string $ctaHref = null,
        ?array $meta = null,
    ): InAppNotification {
        $notification = InAppNotification::query()->create([
            'recipient_guard' => $recipientGuard,
            'recipient_id' => $recipientId,
            'category' => $category,
            'icon_type' => $iconType,
            'title' => $title,
            'body' => $body,
            'cta_label' => $ctaLabel,
            'cta_href' => $ctaHref,
            'meta_json' => $meta,
        ]);

        try {
            event(new NotificationCreated($notification));
        } catch (Throwable) {
            // Do not fail HTTP transactions if broadcaster is disconnected locally.
        }

        return $notification;
    }

    public function listForUser(
        string $guard,
        string $userId,
        ?string $filter = null,
        int $limit = 50,
    ): Collection {
        return InAppNotification::query()
            ->where('recipient_guard', $guard)
            ->where('recipient_id', $userId)
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when(
                $filter && ! in_array($filter, ['all', 'unread'], true),
                fn ($q) => $q->where('category', $filter),
            )
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public function unreadCount(string $guard, string $userId): int
    {
        return InAppNotification::query()
            ->where('recipient_guard', $guard)
            ->where('recipient_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(string $guard, string $userId, string $notificationId): ?InAppNotification
    {
        $notification = InAppNotification::query()
            ->where('id', $notificationId)
            ->where('recipient_guard', $guard)
            ->where('recipient_id', $userId)
            ->first();

        if (! $notification) {
            return null;
        }

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return $notification;
    }

    public function markAllRead(string $guard, string $userId): int
    {
        return InAppNotification::query()
            ->where('recipient_guard', $guard)
            ->where('recipient_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
