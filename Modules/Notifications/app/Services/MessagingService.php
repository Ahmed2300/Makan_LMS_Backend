<?php

declare(strict_types=1);

namespace Modules\Notifications\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Notifications\Events\MessageSent;
use Modules\Notifications\Models\Conversation;
use Modules\Notifications\Models\Message;
use Modules\Shared\Enums\ApprovalStatus;
use Throwable;

class MessagingService
{
    public function __construct(
        private readonly InAppNotificationService $notifications,
    ) {}

    public function listConversations(Authenticatable $user): Collection
    {
        $guard = $this->resolveGuard($user);

        $query = Conversation::query()
            ->with([
                'parent:id,name,parent_code',
                'teacher:id,name,teacher_code,specialty',
                'student:id,name,student_code,grade_level',
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at');

        if ($guard === 'parent') {
            $query->where('parent_id', $user->getAuthIdentifier());
        } elseif ($guard === 'teacher') {
            $query->where('teacher_id', $user->getAuthIdentifier());
        } else {
            return collect();
        }

        return $query->get()->map(fn (Conversation $conv): array => $this->formatConversationSummary($conv, $guard, (string) $user->getAuthIdentifier()));
    }

    public function startOrFindConversation(
        ParentGuardian $parent,
        string $teacherId,
        ?string $studentId = null,
        ?string $initialMessage = null,
    ): array {
        $teacher = Teacher::query()
            ->where('id', $teacherId)
            ->where('approval_status', ApprovalStatus::Active)
            ->first();

        if (! $teacher) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Teacher not found or not active.',
            ], 404));
        }

        $student = null;
        if ($studentId !== null && $studentId !== '') {
            $isLinked = $parent->students()
                ->where('students.id', $studentId)
                ->wherePivot('status', 'ACTIVE')
                ->exists();

            if (! $isLinked) {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'message' => 'You can only start conversations for your own linked students.',
                    'error_code' => 'STUDENT_NOT_OWNED',
                ], 403));
            }

            $student = Student::query()->find($studentId);
        }

        $conversation = Conversation::query()
            ->where('parent_id', $parent->id)
            ->where('teacher_id', $teacher->id)
            ->when(
                $student !== null,
                fn ($q) => $q->where('student_id', $student->id),
                fn ($q) => $q->whereNull('student_id'),
            )
            ->first();

        if (! $conversation) {
            $conversation = Conversation::query()->create([
                'parent_id' => $parent->id,
                'teacher_id' => $teacher->id,
                'student_id' => $student?->id,
                'subject_label' => $teacher->specialty,
                'last_message_at' => now(),
            ]);
        }

        if ($initialMessage !== null && trim($initialMessage) !== '') {
            $this->sendMessage($parent, $conversation->id, trim($initialMessage));
        }

        $conversation->load([
            'parent:id,name,parent_code',
            'teacher:id,name,teacher_code,specialty',
            'student:id,name,student_code,grade_level',
            'messages',
        ]);

        return $this->formatConversationDetail($conversation, 'parent', $parent->id);
    }

    public function showConversation(Authenticatable $user, string $conversationId): array
    {
        $guard = $this->resolveGuard($user);
        $userId = (string) $user->getAuthIdentifier();
        $conversation = $this->findAuthorizedConversation($guard, $userId, $conversationId);

        // Mark incoming messages from the other party as read
        Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_guard', '!=', $guard)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $conversation->load([
            'parent:id,name,parent_code',
            'teacher:id,name,teacher_code,specialty',
            'student:id,name,student_code,grade_level',
            'messages',
        ]);

        return $this->formatConversationDetail($conversation, $guard, $userId);
    }

    public function sendMessage(Authenticatable $user, string $conversationId, string $body): array
    {
        $guard = $this->resolveGuard($user);
        $userId = (string) $user->getAuthIdentifier();
        $conversation = $this->findAuthorizedConversation($guard, $userId, $conversationId);

        $message = DB::transaction(function () use ($conversation, $guard, $userId, $body): Message {
            $msg = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_guard' => $guard,
                'sender_id' => $userId,
                'body' => trim($body),
            ]);

            $conversation->last_message_at = $msg->created_at ?? now();
            $conversation->save();

            return $msg;
        });

        $recipientGuard = $guard === 'parent' ? 'teacher' : 'parent';
        $recipientId = $guard === 'parent' ? (string) $conversation->teacher_id : (string) $conversation->parent_id;

        try {
            event(new MessageSent($message, $recipientGuard, $recipientId));
        } catch (Throwable) {
            // Safe when broadcast driver is null
        }

        $senderName = (string) ($user->name ?? 'مستخدم مكان');
        $preview = mb_strlen($message->body) > 90 ? mb_substr($message->body, 0, 90).'...' : $message->body;
        $this->notifications->notify(
            recipientGuard: $recipientGuard,
            recipientId: $recipientId,
            category: 'messages',
            iconType: 'message',
            title: "رسالة جديدة من {$senderName}",
            body: $preview,
            ctaLabel: 'فتح المحادثة',
            ctaHref: $recipientGuard === 'teacher' ? '/teacher/messages' : '/parent/messages',
            meta: ['conversation_id' => $conversation->id, 'message_id' => $message->id],
        );

        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_guard' => $message->sender_guard,
            'sender_id' => $message->sender_id,
            'body' => $message->body,
            'read_at' => $message->read_at?->toIso8601String(),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    public function unreadMessagesCount(string $guard, string $userId): int
    {
        if ($guard !== 'parent' && $guard !== 'teacher') {
            return 0;
        }

        $column = $guard === 'parent' ? 'conversations.parent_id' : 'conversations.teacher_id';

        return Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where($column, $userId)
            ->where('messages.sender_guard', '!=', $guard)
            ->whereNull('messages.read_at')
            ->count();
    }

    private function resolveGuard(Authenticatable $user): string
    {
        if ($user instanceof ParentGuardian) {
            return 'parent';
        }
        if ($user instanceof Teacher) {
            return 'teacher';
        }

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Messaging is available for parents and teachers only.',
        ], 403));
    }

    private function findAuthorizedConversation(string $guard, string $userId, string $conversationId): Conversation
    {
        $conversation = Conversation::query()->find($conversationId);
        if (! $conversation) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Conversation not found.',
            ], 404));
        }

        $authorized = ($guard === 'parent' && (string) $conversation->parent_id === $userId)
            || ($guard === 'teacher' && (string) $conversation->teacher_id === $userId);

        if (! $authorized) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403));
        }

        return $conversation;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatConversationSummary(Conversation $conv, string $viewerGuard, string $viewerId): array
    {
        $lastMessage = $conv->messages()->latest('created_at')->first();
        $unreadCount = Message::query()
            ->where('conversation_id', $conv->id)
            ->where('sender_guard', '!=', $viewerGuard)
            ->whereNull('read_at')
            ->count();

        return [
            'id' => $conv->id,
            'subject_label' => $conv->subject_label,
            'last_message_at' => $conv->last_message_at?->toIso8601String(),
            'last_message_preview' => $lastMessage?->body,
            'unread_count' => $unreadCount,
            'parent' => $conv->parent ? [
                'id' => $conv->parent->id,
                'name' => $conv->parent->name,
                'parent_code' => $conv->parent->parent_code,
            ] : null,
            'teacher' => $conv->teacher ? [
                'id' => $conv->teacher->id,
                'name' => $conv->teacher->name,
                'teacher_code' => $conv->teacher->teacher_code,
                'specialty' => $conv->teacher->specialty,
            ] : null,
            'student' => $conv->student ? [
                'id' => $conv->student->id,
                'name' => $conv->student->name,
                'student_code' => $conv->student->student_code,
                'grade_level' => $conv->student->grade_level,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatConversationDetail(Conversation $conv, string $viewerGuard, string $viewerId): array
    {
        $summary = $this->formatConversationSummary($conv, $viewerGuard, $viewerId);
        $summary['messages'] = $conv->messages->map(fn (Message $m): array => [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_guard' => $m->sender_guard,
            'sender_id' => $m->sender_id,
            'body' => $m->body,
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ])->values()->all();

        return $summary;
    }
}
