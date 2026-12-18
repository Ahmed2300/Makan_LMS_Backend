<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Tests\TestCase;

class TeacherApprovalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function createTeacher(ApprovalStatus $status, string $suffix): Teacher
    {
        return Teacher::query()->create([
            'teacher_code' => 'MK-T'.$suffix,
            'name' => 'Teacher '.$suffix,
            'email_normalized' => 'teacher_'.$suffix.'@example.com',
            'phone_e164' => '+20109999'.str_pad($suffix, 4, '0', STR_PAD_LEFT),
            'password_hash' => Hash::make('Secret#2026!'),
            'is_public_visible' => $status === ApprovalStatus::Active,
            'approval_status' => $status,
            'account_settings' => [],
            'consent_at' => now(),
        ]);
    }

    public function test_pending_teacher_can_access_allowed_endpoints_and_gets_403_on_operational_endpoints(): void
    {
        $teacher = $this->createTeacher(ApprovalStatus::PendingApproval, '101');
        $token = $teacher->createToken('test-pending')->plainTextToken;

        // Allowed endpoints for PENDING_APPROVAL
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/notifications')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/realtime/pulse')->assertStatus(200);

        // Forbidden endpoints for PENDING_APPROVAL
        $this->withToken($token)->getJson('/api/v1/teacher/dashboard')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/teacher/profile')->assertStatus(403);
        $this->withToken($token)->putJson('/api/v1/teacher/profile', ['bio' => 'test'])->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/teacher/documents')->assertStatus(403);
        $this->withToken($token)->postJson('/api/v1/teacher/pricing', [])->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/messages/conversations')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/me/referral-info')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/me/dashboard')->assertStatus(403);

        // Logout still works
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertStatus(200);
    }

    public function test_active_teacher_can_access_all_teacher_endpoints(): void
    {
        $teacher = $this->createTeacher(ApprovalStatus::Active, '102');
        $token = $teacher->createToken('test-active')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/teacher/dashboard')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/teacher/profile')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/teacher/documents')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/messages/conversations')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/me/referral-info')->assertStatus(200);
        $this->withToken($token)->getJson('/api/v1/me/dashboard')->assertStatus(200);
    }

    public function test_rejected_and_suspended_teachers_are_blocked_on_login_and_with_existing_tokens(): void
    {
        foreach ([ApprovalStatus::Rejected, ApprovalStatus::Suspended] as $idx => $status) {
            $suffix = (string) (200 + $idx);
            $teacher = $this->createTeacher($status, $suffix);

            $this->postJson('/api/v1/auth/login', [
                'guard' => 'teacher',
                'identifier' => $teacher->email_normalized,
                'password' => 'Secret#2026!',
            ])->assertStatus(403);

            $token = $teacher->createToken('old-token')->plainTextToken;
            $this->withToken($token)->getJson('/api/v1/teacher/dashboard')->assertStatus(403);
            $this->withToken($token)->getJson('/api/v1/teacher/profile')->assertStatus(403);
            $this->withToken($token)->getJson('/api/v1/messages/conversations')->assertStatus(403);
        }
    }
}
