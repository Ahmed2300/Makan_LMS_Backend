<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Services\CloudflareR2UploadService;
use Modules\Teachers\Http\Requests\StoreTeacherPricingRequest;
use Modules\Teachers\Http\Requests\UpdateTeacherProfileRequest;
use Modules\Teachers\Http\Requests\UploadTeacherMediaRequest;
use Modules\Teachers\Http\Resources\TeacherDirectoryResource;
use Modules\Teachers\Services\TeacherProfileService;
use RuntimeException;

class TeacherProfileController extends BaseApiController
{
    public function __construct(
        private readonly TeacherProfileService $service,
        private readonly CloudflareR2UploadService $r2,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $teacher = $request->user()->load(['subjects', 'curricula', 'pricing', 'introVideo', 'media']);

        return $this->ok((new TeacherDirectoryResource($teacher))->resolve($request));
    }

    public function uploadAvatar(UploadTeacherMediaRequest $request): JsonResponse
    {
        $teacher = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'teacher-avatar-'.($teacher->teacher_code ?: $teacher->id),
                'teachers/avatars'
            );

            $teacher->update(['avatar_url' => $uploaded['url']]);

            return $this->ok(['avatar_url' => $uploaded['url']], 'تم رفع الصورة الشخصية بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }

    public function uploadCover(UploadTeacherMediaRequest $request): JsonResponse
    {
        $teacher = $request->user();

        try {
            $uploaded = $this->r2->upload(
                $request->file('file'),
                'teacher-cover-'.($teacher->teacher_code ?: $teacher->id),
                'teachers/covers'
            );

            $teacher->update(['cover_url' => $uploaded['url']]);

            return $this->ok(['cover_url' => $uploaded['url']], 'تم رفع صورة الغلاف بنجاح.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }

    public function update(UpdateTeacherProfileRequest $request): JsonResponse
    {
        $teacher = $this->service->updateProfile($request->user(), $request->validated());

        return $this->ok((new TeacherDirectoryResource($teacher))->resolve($request), 'Teacher profile updated.');
    }

    public function storePricing(StoreTeacherPricingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $pricing = $this->service->addOrUpdatePricing(
            $request->user(),
            $data['currency'],
            (float) $data['price_per_session']
        );

        return $this->created($pricing, 'Teacher pricing saved.');
    }

    public function destroyPricing(Request $request, string $id): JsonResponse
    {
        if (! $this->service->removePricing($request->user(), $id)) {
            return $this->error('Pricing entry not found.', 404);
        }

        return $this->ok(null, 'Pricing entry deleted.');
    }
}
