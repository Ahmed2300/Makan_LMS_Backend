<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Admin\Models\AuditLog;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Tests\TestCase;

class LogoutFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_five_roles_logout_destroys_current_device_tokens_only_and_logs_audit(): void
    {
        $admin = Admin::query()->firstOrFail();
        $admin->password_hash = Hash::make('AdminPass123!');
        $admin->save();

        $agent = Agent::query()->create([
            'agent_code' => 'AG-8001',
            'name' => 'Agent Logout',
            'email_normalized' => 'agent8001@example.com',
            'phone_e164' => '+201000008001',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
        ]);

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T801',
            'name' => 'Teacher Logout',
            'email_normalized' => 'teacher801@example.com',
            'phone_e164' => '+201000008002',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
        ]);

        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-8001',
            'name' => 'Parent Logout',
            'email_normalized' => 'parent8001@example.com',
            'phone_e164' => '+201000008003',
            'password_hash' => Hash::make('Password123!'),
        ]);

        $student = Student::query()->create([
            'student_code' => 'STD-8001',
            'name' => 'Student Logout',
            'grade_level' => 'الصف الثاني الثانوي',
            'birth_date' => '2008-01-01',
            'email_normalized' => 'student8001@example.com',
            'phone_e164' => '+201000008004',
            'password_hash' => Hash::make('Password123!'),
        ]);

        $cases = [
            ['guard' => 'agent', 'url' => '/api/v1/auth/login', 'payload' => ['guard' => 'agent', 'identifier' => 'agent8001@example.com', 'password' => 'Password123!', 'entry_point' => 'unified'], 'expected_entry' => 'unified'],
            ['guard' => 'teacher', 'url' => '/api/v1/auth/login', 'payload' => ['guard' => 'teacher', 'identifier' => 'teacher801@example.com', 'password' => 'Password123!', 'entry_point' => 'unified'], 'expected_entry' => 'unified'],
            ['guard' => 'parent', 'url' => '/api/v1/auth/login', 'payload' => ['guard' => 'parent', 'identifier' => 'parent8001@example.com', 'password' => 'Password123!', 'entry_point' => 'unified'], 'expected_entry' => 'unified'],
            ['guard' => 'student', 'url' => '/api/v1/auth/login/student-code', 'payload' => ['student_code' => 'STD-8001', 'password' => 'Password123!', 'entry_point' => 'unified'], 'expected_entry' => 'unified'],
            ['guard' => 'admin', 'url' => '/api/v1/auth/admin/login', 'payload' => ['email' => $admin->email_normalized, 'password' => 'AdminPass123!', 'entry_point' => 'admin'], 'expected_entry' => 'admin'],
        ];

        foreach ($cases as $c) {
            // Device A
            $loginA = $this->postJson($c['url'], $c['payload'])->assertOk();
            $accessA = (string) $loginA->json('data.tokens.access_token');
            $refreshA = (string) $loginA->json('data.tokens.refresh_token');

            // Device B
            $loginB = $this->postJson($c['url'], $c['payload'])->assertOk();
            $accessB = (string) $loginB->json('data.tokens.access_token');

            // Logout Device A
            $this->withToken($accessA)
                ->postJson('/api/v1/auth/logout', ['refresh_token' => $refreshA])
                ->assertOk()
                ->assertJsonPath('data.logged_out', true)
                ->assertJsonPath('data.entry_point', $c['expected_entry']);

            // Old access & refresh tokens on Device A are invalidated (401)
            $this->withToken($accessA)->getJson('/api/v1/auth/me')->assertStatus(401);
            $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refreshA])->assertStatus(401);

            // Device B remains authenticated
            $this->withToken($accessB)
                ->getJson('/api/v1/auth/me')
                ->assertOk()
                ->assertJsonPath('data.guard', $c['guard'])
                ->assertJsonPath('data.entry_point', $c['expected_entry']);

            // Audit log recorded
            $this->assertTrue(
                AuditLog::query()
                    ->where('action', 'account.logout')
                    ->where('actor_type', $c['guard'])
                    ->exists()
            );
        }
    }

    public function test_admin_logging_in_via_unified_returns_to_unified_and_raw_redirect_is_rejected(): void
    {
        $admin = Admin::query()->firstOrFail();
        $admin->password_hash = Hash::make('AdminPass123!');
        $admin->save();

        // Reject arbitrary raw URL in entry_point
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => $admin->email_normalized,
            'password' => 'AdminPass123!',
            'entry_point' => 'https://evil.example.com',
        ])->assertStatus(422);

        $login = $this->postJson('/api/v1/auth/admin/login', [
            'email' => $admin->email_normalized,
            'password' => 'AdminPass123!',
            'entry_point' => 'unified',
        ])->assertOk();

        $access = (string) $login->json('data.tokens.access_token');
        $refresh = (string) $login->json('data.tokens.refresh_token');

        $this->withToken($access)
            ->postJson('/api/v1/auth/logout', ['refresh_token' => $refresh])
            ->assertOk()
            ->assertJsonPath('data.entry_point', 'unified');
    }

    public function test_logout_is_idempotent_for_expired_or_missing_session(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-8099',
            'name' => 'Expired Parent',
            'email_normalized' => 'expiredparent@example.com',
            'phone_e164' => '+201000008099',
            'password_hash' => Hash::make('Password123!'),
        ]);

        $expiredToken = $parent->createToken(
            'access-token',
            ['auth:access', 'entry:unified'],
            now()->subMinutes(10)
        )->plainTextToken;

        $this->withToken($expiredToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true)
            ->assertJsonPath('data.entry_point', 'unified');

        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_id', $parent->id)->count());

        // Missing token also succeeds idempotently
        $this->postJson('/api/v1/auth/logout', ['entry_point' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.logged_out', true)
            ->assertJsonPath('data.entry_point', 'admin');
    }
}
