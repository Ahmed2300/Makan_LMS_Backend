<?php

declare(strict_types=1);

namespace Modules\Auth\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Auth\Repositories\Contracts\GuardIdentityRepositoryInterface;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Contracts\PlatformSettingsContract;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Enums\MediaProvider;
use Modules\Shared\Events\AccountRegistered;
use Modules\Teachers\Models\MediaAsset;
use Modules\Teachers\Models\Subject;

class TeacherAuthService extends AbstractGuardAuthService
{
    public function __construct(
        GuardIdentityRepositoryInterface $identities,
        IdentityUniquenessService $a03Guard,
        private readonly CodeGeneratorContract $codes,
        private readonly PlatformSettingsContract $settings,
    ) {
        parent::__construct($identities, $a03Guard);
    }

    public function guardType(): GuardType
    {
        return GuardType::Teacher;
    }

    public function register(array $data, ?string $ip = null): array
    {
        $normalized = $this->a03Guard->assertUniqueAcrossAllGuards(
            $data['email'],
            $data['phone'],
            GuardType::Teacher,
            $ip
        );

        $publicSettings = $this->settings->allPublic();
        $requiresAgentReferral = (bool) ($publicSettings['teacher_requires_agent_referral'] ?? true);

        $agent = null;
        if ($requiresAgentReferral && empty($data['referral_code'])) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'error_code' => 'AGENT_REFERRAL_REQUIRED',
                'message' => 'An active agent referral code is required for teacher registration.',
            ], 422));
        }

        if (! empty($data['referral_code'])) {
            $resolved = $this->codes->validateReferralCode((string) $data['referral_code']);
            if (! $resolved || $resolved['type'] !== 'agent') {
                throw new HttpResponseException(response()->json([
                    'success' => false,
                    'error_code' => 'INVALID_AGENT_REFERRAL',
                    'message' => 'Invalid or inactive agent referral code.',
                ], 422));
            }
            $agent = Agent::query()->findOrFail($resolved['owner_id']);
        }

        $teacher = DB::transaction(function () use ($data, $normalized, $agent, $ip): Teacher {
            $teacherCode = $agent
                ? $this->codes->nextCode('teacher:agent:'.$agent->id, str_replace('-', '', (string) $agent->agent_code).'-T', 3)
                : $this->codes->nextCode('teacher:direct', 'MK-T', 3);

            $teacher = Teacher::query()->create([
                'teacher_code' => $teacherCode,
                'agent_id' => $agent?->id,
                'name' => $data['name'],
                'email_normalized' => $normalized['email_normalized'],
                'phone_e164' => $normalized['phone_e164'],
                'password_hash' => Hash::make($data['password']),
                'specialty' => $data['specialty'] ?? null,
                'bio' => $data['bio'] ?? null,
                'instapay_handle' => $data['instapay_handle'] ?? null,
                'is_public_visible' => false,
                'approval_status' => ApprovalStatus::PendingApproval,
                'account_settings' => $data['account_settings'] ?? [],
                'consent_at' => now(),
            ]);

            if (! empty($data['video_url'])) {
                $asset = MediaAsset::query()->create([
                    'owner_type' => 'teacher',
                    'owner_id' => $teacher->id,
                    'provider' => MediaProvider::from($data['video_provider'] ?? 'youtube'),
                    'url_or_key' => $data['video_url'],
                ]);
                $teacher->intro_video_asset_id = $asset->id;
                $teacher->save();
            }

            $subjectIds = [];
            if (! empty($data['subject_ids']) && is_array($data['subject_ids'])) {
                $subjectIds = array_merge($subjectIds, $data['subject_ids']);
            }
            if (! empty($data['subject_names']) && is_array($data['subject_names'])) {
                foreach ($data['subject_names'] as $rawName) {
                    $cleanName = trim((string) $rawName);
                    if ($cleanName === '') {
                        continue;
                    }
                    $subject = Subject::query()
                        ->where('name_ar', $cleanName)
                        ->orWhere('name_en', $cleanName)
                        ->first();

                    if (! $subject) {
                        $baseSlug = Str::slug($cleanName) ?: 'sub';
                        $slug = $baseSlug.'-'.Str::lower(Str::random(5));
                        $subject = Subject::query()->create([
                            'slug' => $slug,
                            'name_ar' => $cleanName,
                            'name_en' => $cleanName,
                            'is_active' => true,
                        ]);
                    }
                    $subjectIds[] = $subject->id;
                }
            }

            if ($subjectIds !== []) {
                $syncPayload = [];
                foreach (array_unique($subjectIds) as $subjectId) {
                    $syncPayload[$subjectId] = ['id' => (string) Str::uuid(), 'created_at' => now()];
                }
                $teacher->subjects()->sync($syncPayload);
            }

            event(new AccountRegistered(
                guard: 'teacher',
                userId: $teacher->id,
                email: $teacher->email_normalized,
                name: $teacher->name,
                roleLabelAr: 'مدرس',
                requiresApproval: true,
                meta: ['teacher_code' => $teacherCode],
                ip: $ip,
            ));

            return $teacher->fresh(['subjects', 'introVideo']);
        });

        return [
            'id' => $teacher->id,
            'teacher_code' => $teacher->teacher_code,
            'approval_status' => $teacher->approval_status->value,
            'agent_id' => $teacher->agent_id,
            'subjects' => $teacher->subjects,
            'tokens' => $this->issueUserTokens($teacher),
        ];
    }

    protected function validateBeforeLogin(Authenticatable $user): void
    {
        if (! $user instanceof Teacher) {
            return;
        }

        if (in_array($user->approval_status, [ApprovalStatus::Rejected, ApprovalStatus::Suspended], true)) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Account is rejected or suspended.',
            ], 403));
        }
    }
}
