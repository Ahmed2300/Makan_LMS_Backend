<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Modules\Admin\Http\Requests\AdminUploadImageRequest;
use Modules\Admin\Http\Resources\AuditLogResource;
use Modules\Admin\Models\AuditLog;
use Modules\Auth\Models\Admin;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Services\CloudflareR2UploadService;
use Modules\Shared\Support\IdentityNormalizer;
use RuntimeException;

class AdminProfileController extends BaseApiController
{
    public function __construct(
        private readonly CloudflareR2UploadService $r2,
        private readonly AuditLoggerContract $auditLogger,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $recentLogs = AuditLog::query()
            ->where('actor_id', $admin->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $lastLogin = AuditLog::query()
            ->where('actor_id', $admin->id)
            ->where('action', 'like', '%login%')
            ->orderByDesc('created_at')
            ->value('created_at');

        return $this->ok([
            'profile' => $this->formatProfile($admin, $lastLogin?->toIso8601String()),
            'recent_actions' => AuditLogResource::collection($recentLogs)->resolve($request),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        $emailNormalized = IdentityNormalizer::normalizeEmail($data['email']);
        $phoneE164 = IdentityNormalizer::normalizePhoneE164($data['phone']);

        $request->merge([
            'email_normalized' => $emailNormalized,
            'phone_e164' => $phoneE164,
        ]);

        $request->validate([
            'email_normalized' => [
                'required',
                Rule::unique('admins', 'email_normalized')->ignore($admin->id),
            ],
            'phone_e164' => [
                'required',
                Rule::unique('admins', 'phone_e164')->ignore($admin->id),
            ],
        ]);

        $admin->update([
            'name' => trim($data['name']),
            'email_normalized' => $emailNormalized,
            'phone_e164' => $phoneE164,
        ]);

        $this->auditLogger->log(
            actorType: 'admin',
            actorId: (string) $admin->id,
            action: 'admin.profile.updated',
            targetType: 'admin',
            targetId: (string) $admin->id,
            meta: ['name' => $admin->name],
            ip: $request->ip(),
        );

        return $this->ok([
            'profile' => $this->formatProfile($admin->fresh()),
        ], 'تم تحديث البيانات الأساسية بنجاح.');
    }

    public function updatePassword(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $admin->update([
            'password_hash' => Hash::make($data['password']),
        ]);

        $this->auditLogger->log(
            actorType: 'admin',
            actorId: (string) $admin->id,
            action: 'admin.profile.password_updated',
            targetType: 'admin',
            targetId: (string) $admin->id,
            meta: [],
            ip: $request->ip(),
        );

        return $this->ok(null, 'تم تحديث كلمة المرور بنجاح.');
    }

    public function uploadAvatar(AdminUploadImageRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'admin-avatar-'.$admin->id,
                'admins/avatars'
            );

            $admin->update(['avatar_url' => $uploaded['url']]);

            $this->auditLogger->log(
                actorType: 'admin',
                actorId: (string) $admin->id,
                action: 'admin.profile.avatar_updated',
                targetType: 'admin',
                targetId: (string) $admin->id,
                meta: ['url' => $uploaded['url']],
                ip: $request->ip(),
            );

            return $this->ok([
                'avatar_url' => $uploaded['url'],
                'profile' => $this->formatProfile($admin->fresh()),
            ], 'تم تحديث الصورة الشخصية بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }

    public function uploadCover(AdminUploadImageRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'admin-cover-'.$admin->id,
                'admins/covers'
            );

            $admin->update(['cover_url' => $uploaded['url']]);

            $this->auditLogger->log(
                actorType: 'admin',
                actorId: (string) $admin->id,
                action: 'admin.profile.cover_updated',
                targetType: 'admin',
                targetId: (string) $admin->id,
                meta: ['url' => $uploaded['url']],
                ip: $request->ip(),
            );

            return $this->ok([
                'cover_url' => $uploaded['url'],
                'profile' => $this->formatProfile($admin->fresh()),
            ], 'تم تحديث صورة الغلاف بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProfile(Admin $admin, ?string $lastLoginAt = null): array
    {
        return [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email_normalized,
            'phone' => $admin->phone_e164,
            'rbac_role' => $admin->rbac_role,
            'is_active' => (bool) $admin->is_active,
            'avatar_url' => $admin->avatar_url,
            'cover_url' => $admin->cover_url,
            'last_login_at' => $lastLoginAt,
        ];
    }
}
