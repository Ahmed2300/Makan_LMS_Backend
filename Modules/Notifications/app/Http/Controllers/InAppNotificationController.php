<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Notifications\Models\InAppNotification;
use Modules\Notifications\Services\InAppNotificationService;
use Modules\Shared\Http\Controllers\BaseApiController;

class InAppNotificationController extends BaseApiController
{
    public function __construct(
        private readonly InAppNotificationService $notifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $guard = $this->guardOf($request);
        $userId = (string) $request->user()->getAuthIdentifier();
        $filter = $request->query('filter');

        $items = $this->notifications->listForUser(
            $guard,
            $userId,
            is_string($filter) ? $filter : null,
        );

        return $this->ok([
            'items' => $items->map(fn (InAppNotification $n): array => [
                'id' => $n->id,
                'category' => $n->category,
                'icon_type' => $n->icon_type,
                'title' => $n->title,
                'body' => $n->body,
                'cta_label' => $n->cta_label,
                'cta_href' => $n->cta_href,
                'meta_json' => $n->meta_json,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values()->all(),
            'unread_count' => $this->notifications->unreadCount($guard, $userId),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $guard = $this->guardOf($request);
        $userId = (string) $request->user()->getAuthIdentifier();

        $updated = $this->notifications->markRead($guard, $userId, $id);
        if (! $updated) {
            return $this->notFound('Notification not found.');
        }

        return $this->ok([
            'id' => $updated->id,
            'read_at' => $updated->read_at?->toIso8601String(),
            'unread_count' => $this->notifications->unreadCount($guard, $userId),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $guard = $this->guardOf($request);
        $userId = (string) $request->user()->getAuthIdentifier();

        $count = $this->notifications->markAllRead($guard, $userId);

        return $this->ok([
            'marked_count' => $count,
            'unread_count' => 0,
        ]);
    }

    private function guardOf(Request $request): string
    {
        $user = $request->user();

        return method_exists($user, 'guardName') ? $user->guardName() : 'user';
    }
}
