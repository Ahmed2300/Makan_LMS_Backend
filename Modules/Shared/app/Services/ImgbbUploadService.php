<?php

declare(strict_types=1);

namespace Modules\Shared\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ImgbbUploadService
{
    /**
     * Upload an image file to ImgBB cloud storage.
     *
     * @return array{
     *   url: string,
     *   display_url: string,
     *   thumb_url: ?string,
     *   delete_url: ?string,
     *   width: ?int,
     *   height: ?int,
     *   size: ?int
     * }
     */
    public function upload(UploadedFile $file, ?string $name = null): array
    {
        $apiKey = (string) config('services.imgbb.key', '');
        $endpoint = (string) config('services.imgbb.endpoint', 'https://api.imgbb.com/1/upload');

        if ($apiKey === '') {
            $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
            $path = Storage::disk('public')->putFileAs('uploads', $file, $filename);

            if (! is_string($path) || $path === '') {
                throw new RuntimeException('Unable to store uploaded image locally.');
            }

            $baseUrl = rtrim((string) config('filesystems.disks.public.url', '/storage'), '/');
            $url = $baseUrl.'/'.$path;

            return [
                'url' => $url,
                'display_url' => $url,
                'thumb_url' => null,
                'delete_url' => null,
                'width' => null,
                'height' => null,
                'size' => null,
            ];
        }

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new RuntimeException('Unable to read uploaded file contents.');
        }

        $payload = [
            'key' => $apiKey,
            'image' => base64_encode($contents),
        ];

        $resolvedName = $name ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        if ($resolvedName !== '') {
            $payload['name'] = $resolvedName;
        }

        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Unable to allocate memory stream for upload.');
        }

        fwrite($stream, http_build_query($payload));
        rewind($stream);

        $response = Http::withHeaders([
            'Accept' => 'application/json',
        ])
            ->timeout(30)
            ->withBody($stream, 'application/x-www-form-urlencoded')
            ->post($endpoint);

        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || ! ($json['success'] ?? false)) {
            $errorMessage = is_array($json)
                ? (string) data_get($json, 'error.message', 'ImgBB upload failed.')
                : 'ImgBB upload failed.';

            throw new RuntimeException($errorMessage);
        }

        $data = (array) ($json['data'] ?? []);
        $url = (string) ($data['url'] ?? '');

        if ($url === '') {
            throw new RuntimeException('ImgBB did not return an image URL.');
        }

        return [
            'url' => $url,
            'display_url' => (string) ($data['display_url'] ?? $url),
            'thumb_url' => isset($data['thumb']['url']) ? (string) $data['thumb']['url'] : null,
            'delete_url' => isset($data['delete_url']) ? (string) $data['delete_url'] : null,
            'width' => isset($data['width']) ? (int) $data['width'] : null,
            'height' => isset($data['height']) ? (int) $data['height'] : null,
            'size' => isset($data['size']) ? (int) $data['size'] : null,
        ];
    }
}
