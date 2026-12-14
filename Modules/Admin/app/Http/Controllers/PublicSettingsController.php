<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Shared\Contracts\PlatformSettingsContract;
use Modules\Shared\Http\Controllers\BaseApiController;

class PublicSettingsController extends BaseApiController
{
    public function __construct(
        private readonly PlatformSettingsContract $settings,
    ) {}

    public function index(): JsonResponse
    {
        return $this->ok($this->settings->allPublic());
    }
}
