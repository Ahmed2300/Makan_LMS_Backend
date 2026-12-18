<?php

declare(strict_types=1);

namespace Modules\Shared\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CloudflareR2UploadService
{
    /**
     * Upload an image file to Cloudflare R2 (S3-compatible) object storage.
     *
     * @return array{
     *   url: string,
     *   display_url: string,
     *   thumb_url: ?string,
     *   delete_url: ?string,
     *   width: ?int,
     *   height: ?int,
     *   size: ?int,
     *   key: string
     * }
     */
    public function upload(UploadedFile $file, ?string $name = null, string $folder = 'uploads'): array
    {
        $accessKeyId = trim((string) config('services.r2.access_key_id', ''));
        $secretAccessKey = trim((string) config('services.r2.secret_access_key', ''));
        $bucket = trim((string) config('services.r2.bucket', ''));
        $endpoint = rtrim(trim((string) config('services.r2.endpoint', '')), '/');
        $publicUrl = rtrim(trim((string) config('services.r2.public_url', '')), '/');
        $region = trim((string) config('services.r2.region', 'auto')) ?: 'auto';

        $isConfigured = $accessKeyId !== ''
            && $secretAccessKey !== ''
            && $bucket !== ''
            && $endpoint !== ''
            && $publicUrl !== '';

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $safeFolder = trim(preg_replace('/[^a-zA-Z0-9\/_-]+/', '-', $folder) ?: 'uploads', '/');
        $safeBaseName = Str::slug($name ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $fileSegment = ($safeBaseName !== '' ? $safeBaseName.'-' : '').Str::uuid().'.'.$extension;
        $objectKey = $safeFolder.'/'.now('UTC')->format('Y/m').'/'.$fileSegment;

        [$width, $height] = $this->resolveDimensions($file);
        $size = $file->getSize() ?: null;

        if (! $isConfigured) {
            if (app()->isProduction()) {
                throw new RuntimeException('Cloudflare R2 storage is not configured.');
            }

            $storedPath = Storage::disk('public')->putFileAs($safeFolder, $file, $fileSegment);
            if (! is_string($storedPath) || $storedPath === '') {
                throw new RuntimeException('Unable to store uploaded image locally.');
            }

            $baseUrl = rtrim((string) config('filesystems.disks.public.url', '/storage'), '/');
            $url = $baseUrl.'/'.$storedPath;

            return [
                'url' => $url,
                'display_url' => $url,
                'thumb_url' => null,
                'delete_url' => null,
                'width' => $width,
                'height' => $height,
                'size' => $size,
                'key' => $storedPath,
            ];
        }

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new RuntimeException('Unable to read uploaded file contents.');
        }

        $mimeType = $file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream';
        $encodedKey = implode('/', array_map('rawurlencode', explode('/', $objectKey)));
        $canonicalUri = '/'.rawurlencode($bucket).'/'.$encodedKey;
        $uploadUrl = $endpoint.$canonicalUri;

        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        $port = parse_url($endpoint, PHP_URL_PORT);
        if ($port !== null && ! in_array($port, [80, 443], true)) {
            $host .= ':'.$port;
        }

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash('sha256', $contents);

        $canonicalHeaders = "content-type:{$mimeType}\n"
            ."host:{$host}\n"
            ."x-amz-content-sha256:{$payloadHash}\n"
            ."x-amz-date:{$amzDate}\n";
        $signedHeaders = 'content-type;host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "PUT\n"
            ."{$canonicalUri}\n"
            ."\n"
            ."{$canonicalHeaders}\n"
            ."{$signedHeaders}\n"
            .$payloadHash;

        $algorithm = 'AWS4-HMAC-SHA256';
        $credentialScope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = "{$algorithm}\n"
            ."{$amzDate}\n"
            ."{$credentialScope}\n"
            .hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$secretAccessKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = "{$algorithm} Credential={$accessKeyId}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $response = Http::timeout(30)
            ->withHeaders([
                'Host' => $host,
                'Content-Type' => $mimeType,
                'Cache-Control' => 'public, max-age=31536000, immutable',
                'x-amz-content-sha256' => $payloadHash,
                'x-amz-date' => $amzDate,
                'Authorization' => $authorization,
            ])
            ->withBody($contents, $mimeType)
            ->put($uploadUrl);

        if (! $response->successful()) {
            throw new RuntimeException('Cloudflare R2 upload failed (HTTP '.$response->status().').');
        }

        $url = $publicUrl.'/'.$encodedKey;

        return [
            'url' => $url,
            'display_url' => $url,
            'thumb_url' => null,
            'delete_url' => null,
            'width' => $width,
            'height' => $height,
            'size' => $size ?? strlen($contents),
            'key' => $objectKey,
        ];
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveDimensions(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '') {
            return [null, null];
        }

        $info = @getimagesize($realPath);
        if (! is_array($info)) {
            return [null, null];
        }

        return [
            isset($info[0]) ? (int) $info[0] : null,
            isset($info[1]) ? (int) $info[1] : null,
        ];
    }
}
