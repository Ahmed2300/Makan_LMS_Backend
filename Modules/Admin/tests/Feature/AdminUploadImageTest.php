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

    public function test_active_admin_can_upload_image_to_cloudflare_r2(): void
    {
        config()->set('services.r2.access_key_id', 'test-r2-access-key');
        config()->set('services.r2.secret_access_key', 'test-r2-secret-key');
        config()->set('services.r2.bucket', 'makan-media');
        config()->set('services.r2.endpoint', 'https://example.r2.cloudflarestorage.com');
        config()->set('services.r2.public_url', 'https://media.makanedu.com');

        Http::fake([
            'https://example.r2.cloudflarestorage.com/makan-media/*' => Http::response('', 200),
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
            ->assertJsonPath('success', true);

        $this->assertStringStartsWith('https://media.makanedu.com/admins/uploads/', (string) $response->json('data.url'));

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && str_starts_with($request->url(), 'https://example.r2.cloudflarestorage.com/makan-media/admins/uploads/')
                && str_starts_with((string) $request->header('Authorization')[0], 'AWS4-HMAC-SHA256 Credential=test-r2-access-key/');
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
