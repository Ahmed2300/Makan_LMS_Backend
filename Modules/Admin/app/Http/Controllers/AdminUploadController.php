<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Admin\Http\Requests\AdminUploadImageRequest;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Services\CloudflareR2UploadService;
use RuntimeException;

class AdminUploadController extends BaseApiController
{
    public function __construct(
        private readonly CloudflareR2UploadService $r2,
    ) {}

    public function uploadImage(AdminUploadImageRequest $request): JsonResponse
    {
        try {
            $result = $this->r2->upload(
                $request->file('file'),
                $request->string('name')->toString() ?: null,
                'admins/uploads'
            );

            return $this->created($result, 'Image uploaded to Cloudflare R2.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }
}
