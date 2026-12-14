<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\DTOs\UpdateSettingDto;
use Modules\Admin\Http\Requests\UpdatePlatformSettingRequest;
use Modules\Admin\Http\Resources\PlatformSettingResource;
use Modules\Admin\Services\AdminSettingManagementService;
use Modules\Shared\Http\Controllers\BaseApiController;

class AdminSettingController extends BaseApiController
{
    public function __construct(
        private readonly AdminSettingManagementService $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->ok(PlatformSettingResource::collection($this->settings->listAll())->resolve($request));
    }

    public function update(UpdatePlatformSettingRequest $request): JsonResponse
    {
        $setting = $this->settings->update(
            $request->user(),
            UpdateSettingDto::fromArray($request->validated())
        );

        return $this->ok((new PlatformSettingResource($setting))->resolve($request), 'Platform setting updated.');
    }
}
