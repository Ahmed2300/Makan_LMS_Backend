<?php

declare(strict_types=1);

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\ParentGuardian;
use Modules\Notifications\Services\MessagingService;
use Modules\Shared\Http\Controllers\BaseApiController;

class MessagingController extends BaseApiController
{
    public function __construct(
        private readonly MessagingService $messaging,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->ok([
            'conversations' => $this->messaging->listConversations($request->user())->values()->all(),
        ]);
    }

    public function storeConversation(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof ParentGuardian) {
            return $this->error('Only parents can start a new conversation with a teacher.', 403);
        }

        $validated = $request->validate([
            'teacher_id' => ['required', 'uuid'],
            'student_id' => ['sometimes', 'nullable', 'uuid'],
            'initial_message' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $conversation = $this->messaging->startOrFindConversation(
            parent: $user,
            teacherId: (string) $validated['teacher_id'],
            studentId: $validated['student_id'] ?? null,
            initialMessage: $validated['initial_message'] ?? null,
        );

        return $this->created($conversation);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->ok($this->messaging->showConversation($request->user(), $id));
    }

    public function sendMessage(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $message = $this->messaging->sendMessage(
            $request->user(),
            $id,
            (string) $validated['body'],
        );

        return $this->created($message, 'Message sent.');
    }
}
