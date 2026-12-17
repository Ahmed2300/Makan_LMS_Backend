<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Modules\Auth\Models\Admin;
use Tests\TestCase;

class AdminUploadImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/admin/uploads/image', [
            'file' => UploadedFile::fake()->image('banner.png', 200, 200),
        ]);

        $response->assertStatus(401);
    }

    public function test_active_admin_can_upload_image_to_imgbb(): void
    {
        config()->set('services.imgbb.key', 'test-imgbb-key');
        config()->set('services.imgbb.endpoint', 'https://api.imgbb.com/1/upload');

        Http::fake([
            'https://api.imgbb.com/1/upload' => Http::response([
                'success' => true,
                'status' => 200,
                'data' => [
                    'url' => 'https://i.ibb.co/abc123/banner.png',
                    'display_url' => 'https://i.ibb.co/abc123/banner.png',
                    'thumb' => ['url' => 'https://i.ibb.co/abc123/banner_thumb.png'],
                    'delete_url' => 'https://ibb.co/abc123/delete-hash',
                    'width' => 200,
                    'height' => 200,
                    'size' => 1024,
                ],
            ], 200),
        ]);

        $admin = Admin::query()->create([
            'name' => 'Admin Uploader',
            'email_normalized' => 'uploader@makanedu.test',
            'phone_e164' => '+201000000099',
            'password_hash' => Hash::make('Admin@2026!'),
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'rbac_role' => 'super_admin',
            'is_active' => true,
        ]);

        $token = $admin->createToken('test', ['admin:2fa_verified'])->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/admin/uploads/image', [
                'file' => UploadedFile::fake()->image('banner.png', 200, 200),
                'name' => 'makan-banner',
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.url', 'https://i.ibb.co/abc123/banner.png')
            ->assertJsonPath('data.thumb_url', 'https://i.ibb.co/abc123/banner_thumb.png')
            ->assertJsonPath('data.delete_url', 'https://ibb.co/abc123/delete-hash');

        Http::assertSent(function ($request) {
            parse_str($request->body(), $parsed);

            return $request->url() === 'https://api.imgbb.com/1/upload'
                && ($parsed['key'] ?? null) === 'test-imgbb-key'
                && ($parsed['name'] ?? null) === 'makan-banner'
                && ! empty($parsed['image']);
        });
    }

    public function test_non_image_file_fails_validation(): void
    {
        $admin = Admin::query()->create([
            'name' => 'Admin Uploader',
            'email_normalized' => 'uploader2@makanedu.test',
            'phone_e164' => '+201000000098',
            'password_hash' => Hash::make('Admin@2026!'),
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'rbac_role' => 'super_admin',
            'is_active' => true,
        ]);

        $token = $admin->createToken('test', ['admin:2fa_verified'])->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/admin/uploads/image', [
                'file' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }
}
