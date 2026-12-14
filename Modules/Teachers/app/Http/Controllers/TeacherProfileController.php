<?php

declare(strict_types=1);

namespace Modules\Teachers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Teachers\Http\Requests\StoreTeacherPricingRequest;
use Modules\Teachers\Http\Requests\UpdateTeacherProfileRequest;
use Modules\Teachers\Http\Resources\TeacherDirectoryResource;
use Modules\Teachers\Services\TeacherProfileService;

class TeacherProfileController extends BaseApiController
{
    public function __construct(
        private readonly TeacherProfileService $service,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $teacher = $request->user()->load(['subjects', 'pricing', 'introVideo']);

        return $this->ok((new TeacherDirectoryResource($teacher))->resolve($request));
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
