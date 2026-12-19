<?php

declare(strict_types=1);

namespace Modules\Teachers\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Contracts\ApprovalQueueContract;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\MediaProvider;
use Modules\Teachers\Models\MediaAsset;
use Modules\Teachers\Models\TeacherPricing;
use Modules\Teachers\Repositories\Contracts\TeacherRepositoryInterface;

class TeacherProfileService
{
    public function __construct(
        private readonly TeacherRepositoryInterface $teachers,
        private readonly ApprovalQueueContract $approvals,
    ) {}

    public function listPublicDirectory(array $filters, array $exclusivity = [])
    {
        return $this->teachers->paginatePublicVisible($filters, exclusivity: $exclusivity);
    }

    public function showPublicTeacher(string $identifier, array $exclusivity = []): ?Teacher
    {
        return $this->teachers->findPublicVisibleByIdentifier($identifier, $exclusivity);
    }

    public function listSubjects()
    {
        return $this->teachers->activeSubjects();
    }

    public function updateProfile(Teacher $teacher, array $data): Teacher
    {
        return DB::transaction(function () use ($teacher, $data): Teacher {
            if (array_key_exists('video_url', $data) && $data['video_url']) {
                $provider = MediaProvider::from($data['video_provider'] ?? 'youtube');
                $asset = MediaAsset::query()->create([
                    'owner_type' => 'teacher',
                    'owner_id' => $teacher->id,
                    'provider' => $provider,
                    'url_or_key' => $data['video_url'],
                ]);
                $teacher->intro_video_asset_id = $asset->id;
            }

            foreach (['name', 'specialty', 'bio', 'years_of_experience', 'stages', 'teaching_languages', 'instapay_handle', 'price_per_session'] as $field) {
                if (array_key_exists($field, $data)) {
                    $teacher->{$field} = $data[$field];
                }
            }

            if ($teacher->approval_status !== ApprovalStatus::Active) {
                $teacher->approval_status = ApprovalStatus::PendingApproval;
                if (($data['submit_for_review'] ?? false) === true) {
                    $this->approvals->enqueue('teacher', $teacher->id);
                }
            }

            $teacher->save();

            if (isset($data['subject_ids']) && is_array($data['subject_ids'])) {
                $this->teachers->syncSubjects($teacher, $data['subject_ids']);
            }

            if (isset($data['curriculum_ids']) && is_array($data['curriculum_ids'])) {
                $syncPayload = [];
                foreach (array_unique($data['curriculum_ids']) as $curriculumId) {
                    $syncPayload[$curriculumId] = ['id' => (string) Str::uuid(), 'created_at' => now()];
                }
                $teacher->curricula()->sync($syncPayload);
            }

            return $teacher->fresh(['subjects', 'curricula', 'pricing', 'introVideo', 'media']);
        });
    }

    public function addOrUpdatePricing(Teacher $teacher, string $currency, float $price): TeacherPricing
    {
        return TeacherPricing::query()->updateOrCreate(
            ['teacher_id' => $teacher->id, 'currency' => strtoupper($currency)],
            ['price_per_session' => $price]
        );
    }

    public function removePricing(Teacher $teacher, string $pricingId): bool
    {
        $deleted = TeacherPricing::query()
            ->where('id', $pricingId)
            ->where('teacher_id', $teacher->id)
            ->delete();

        return $deleted > 0;
    }
}
