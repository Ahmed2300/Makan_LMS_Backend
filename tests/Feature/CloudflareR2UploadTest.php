<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\Shared\Enums\PayoutMode;
use Tests\TestCase;

class CloudflareR2UploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        config()->set('services.r2.access_key_id', 'test-r2-key');
        config()->set('services.r2.secret_access_key', 'test-r2-secret');
        config()->set('services.r2.bucket', 'makan-media');
        config()->set('services.r2.endpoint', 'https://example.r2.cloudflarestorage.com');
        config()->set('services.r2.public_url', 'https://media.makanedu.com');
        config()->set('services.r2.region', 'auto');
    }

    public function test_all_image_upload_endpoints_upload_to_cloudflare_r2_and_never_imgbb(): void
    {
        Http::fake([
            'https://example.r2.cloudflarestorage.com/makan-media/*' => Http::response('', 200),
        ]);

        $admin = Admin::query()->firstOrFail();
        $adminToken = $admin->createToken('admin-r2')->plainTextToken;

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T777',
            'name' => 'R2 Teacher',
            'email_normalized' => 'r2.teacher@example.com',
            'phone_e164' => '+201099997771',
            'password_hash' => Hash::make('Secret#2026!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);
        $teacherToken = $teacher->createToken('teacher-r2')->plainTextToken;

        $agent = Agent::query()->create([
            'agent_code' => 'AG-7777',
            'name' => 'R2 Agent',
            'email_normalized' => 'r2.agent@example.com',
            'phone_e164' => '+201099997772',
            'password_hash' => Hash::make('Secret#2026!'),
            'payout_mode' => PayoutMode::DirectToTeachers,
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);
        $agentToken = $agent->createToken('agent-r2')->plainTextToken;

        // 1. Admin general upload
        $adminUpload = $this->withToken($adminToken)->postJson('/api/v1/admin/uploads/image', [
            'file' => UploadedFile::fake()->image('banner.png', 300, 150),
            'name' => 'hero-banner',
        ])->assertCreated();
        $this->assertStringStartsWith('https://media.makanedu.com/admins/uploads/', (string) $adminUpload->json('data.url'));

        // 2. Admin avatar & cover
        $adminAvatar = $this->withToken($adminToken)->postJson('/api/v1/admin/profile/avatar', [
            'file' => UploadedFile::fake()->image('admin.jpg', 200, 200),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/admins/avatars/', (string) $adminAvatar->json('data.avatar_url'));

        $adminCover = $this->withToken($adminToken)->postJson('/api/v1/admin/profile/cover', [
            'file' => UploadedFile::fake()->image('admin-cover.png', 800, 300),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/admins/covers/', (string) $adminCover->json('data.cover_url'));

        // 3. Teacher avatar & cover
        $teacherAvatar = $this->withToken($teacherToken)->postJson('/api/v1/teacher/profile/avatar', [
            'file' => UploadedFile::fake()->image('teacher.jpg', 200, 200),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/teachers/avatars/', (string) $teacherAvatar->json('data.avatar_url'));

        $teacherCover = $this->withToken($teacherToken)->postJson('/api/v1/teacher/profile/cover', [
            'file' => UploadedFile::fake()->image('teacher-cover.jpg', 800, 300),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/teachers/covers/', (string) $teacherCover->json('data.cover_url'));

        // 4. Agent avatar & cover
        $agentAvatar = $this->withToken($agentToken)->postJson('/api/v1/agent/profile/avatar', [
            'file' => UploadedFile::fake()->image('agent.jpg', 200, 200),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/agents/avatars/', (string) $agentAvatar->json('data.avatar_url'));

        $agentCover = $this->withToken($agentToken)->postJson('/api/v1/agent/profile/cover', [
            'file' => UploadedFile::fake()->image('agent-cover.jpg', 800, 300),
        ])->assertOk();
        $this->assertStringStartsWith('https://media.makanedu.com/agents/covers/', (string) $agentCover->json('data.cover_url'));

        // Verify 7 PUT requests went to R2 with SigV4 and ZERO to ImgBB
        Http::assertSentCount(7);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'imgbb.com'));
        Http::assertSent(function ($request) {
            $auth = $request->header('Authorization')[0] ?? '';

            return $request->method() === 'PUT'
                && str_starts_with($request->url(), 'https://example.r2.cloudflarestorage.com/makan-media/')
                && str_starts_with($auth, 'AWS4-HMAC-SHA256 Credential=test-r2-key/')
                && ! empty($request->header('x-amz-content-sha256')[0] ?? '')
                && ! empty($request->header('x-amz-date')[0] ?? '');
        });
    }

    public function test_r2_upstream_failure_returns_502(): void
    {
        Http::fake([
            'https://example.r2.cloudflarestorage.com/makan-media/*' => Http::response('AccessDenied', 403),
        ]);

        $admin = Admin::query()->firstOrFail();
        $adminToken = $admin->createToken('admin-r2-fail')->plainTextToken;

        $this->withToken($adminToken)->postJson('/api/v1/admin/uploads/image', [
            'file' => UploadedFile::fake()->image('broken.png', 100, 100),
        ])->assertStatus(502);
    }
}
