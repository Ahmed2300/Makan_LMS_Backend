<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Admin\Http\Requests\AdminUploadImageRequest;
use Modules\Shared\Http\Controllers\BaseApiController;
use Modules\Shared\Services\ImgbbUploadService;
use RuntimeException;

class AdminUploadController extends BaseApiController
{
    public function __construct(
        private readonly ImgbbUploadService $imgbb,
    ) {}

    public function uploadImage(AdminUploadImageRequest $request): JsonResponse
    {
        try {
            $result = $this->imgbb->upload(
                $request->file('file'),
                $request->string('name')->toString() ?: null
            );

            return $this->created($result, 'Image uploaded to ImgBB.');
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 502);
        }
    }
}
