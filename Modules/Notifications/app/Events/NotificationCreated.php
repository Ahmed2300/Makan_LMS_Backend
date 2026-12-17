<?php

declare(strict_types=1);

namespace Modules\Notifications\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Notifications\Models\InAppNotification;

class NotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly InAppNotification $notification,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("makan.user.{$this->notification->recipient_guard}.{$this->notification->recipient_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->notification->id,
            'category' => $this->notification->category,
            'icon_type' => $this->notification->icon_type,
            'title' => $this->notification->title,
            'body' => $this->notification->body,
            'cta_label' => $this->notification->cta_label,
            'cta_href' => $this->notification->cta_href,
            'created_at' => $this->notification->created_at?->toIso8601String(),
        ];
    }
}
