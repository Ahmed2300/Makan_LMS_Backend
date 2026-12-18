<?php

declare(strict_types=1);

namespace Modules\StudentsAndParents\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\Agent;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Services\CloudflareR2UploadService;
use RuntimeException;

class AgentProfileController extends BaseApiController
{
    public function __construct(
        private readonly CloudflareR2UploadService $r2,
        private readonly AuditLoggerContract $auditLogger,
    ) {}

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
        ]);

        /** @var Agent $agent */
        $agent = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'agent-avatar-'.($agent->agent_code ?: $agent->id),
                'agents/avatars'
            );

            $agent->update(['avatar_url' => $uploaded['url']]);

            $this->auditLogger->log(
                actorType: 'agent',
                actorId: (string) $agent->id,
                action: 'agent.profile.avatar_updated',
                targetType: 'agent',
                targetId: (string) $agent->id,
                meta: ['url' => $uploaded['url']],
                ip: $request->ip(),
            );

            return $this->ok(['avatar_url' => $uploaded['url']], 'تم تحديث الصورة الشخصية بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }

    public function uploadCover(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
        ]);

        /** @var Agent $agent */
        $agent = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'agent-cover-'.($agent->agent_code ?: $agent->id),
                'agents/covers'
            );

            $agent->update(['cover_url' => $uploaded['url']]);

            $this->auditLogger->log(
                actorType: 'agent',
                actorId: (string) $agent->id,
                action: 'agent.profile.cover_updated',
                targetType: 'agent',
                targetId: (string) $agent->id,
                meta: ['url' => $uploaded['url']],
                ip: $request->ip(),
            );

            return $this->ok(['cover_url' => $uploaded['url']], 'تم تحديث صورة الغلاف بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }
}
