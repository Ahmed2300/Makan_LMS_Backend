<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Shared\Support\TotpVerifier;
use Tests\TestCase;

class Phase1ReferralsAndRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    public function test_referral_validation_rejects_invalid_and_resolves_active_codes(): void
    {
        $this->getJson('/api/v1/referrals/validate/UNKNOWN-999')->assertStatus(404);

        // Register teacher with invalid referral code -> 422
        $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Bad Ref Teacher',
            'email' => 'badref@example.com',
            'phone' => '01011223344',
            'password' => 'TeacherPass1!',
            'referral_code' => 'AG-9999',
            'terms_accepted' => true,
        ])->assertStatus(422);

        // Direct teacher registration
        $teacherRes = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Mr. Nabil',
            'email' => 'nabil@example.com',
            'phone' => '01011223355',
            'password' => 'TeacherPass1!',
            'terms_accepted' => true,
        ])->assertCreated();

        $teacherCode = $teacherRes->json('data.teacher_code');
        $teacherId = $teacherRes->json('data.id');
        $this->assertSame('MK-T001', $teacherCode);

        // Student registers via teacher referral code -> inherits origin_teacher_id + prefixed code
        $studentRes = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Sara',
            'grade_level' => 'Primary 6',
            'password' => 'StudentPass1!',
            'referral_code' => $teacherCode,
            'terms_accepted' => true,
        ])->assertCreated();

        $studentRes->assertJsonPath('data.student.student_code', 'MK-T001-S0001')
            ->assertJsonPath('data.student.origin_teacher_id', $teacherId);

        $studentToken = $studentRes->json('data.tokens.access_token');

        // Student dashboard works; referral-info forbidden for student
        $this->withToken($studentToken)
            ->getJson('/api/v1/me/dashboard')
            ->assertOk()
            ->assertJsonPath('data.guard', 'student')
            ->assertJsonPath('data.display_code', 'MK-T001-S0001');

        $this->withToken($studentToken)
            ->getJson('/api/v1/me/referral-info')
            ->assertStatus(401);
    }

    public function test_agent_and_teacher_referral_info_and_lookup_endpoints(): void
    {
        // Admin authenticates
        $pending = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->json('data.pending_token');
        $totp = TotpVerifier::codeForTimestamp('JBSWY3DPEHPK3PXP', time());
        $adminToken = $this->withToken($pending)
            ->postJson('/api/v1/auth/admin/2fa/verify', ['code' => $totp])
            ->json('data.tokens.access_token');

        // Agent signup & approve
        $agentId = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Alex Agent',
            'email' => 'alex@example.com',
            'phone' => '01022223333',
            'password' => 'AgentPass1!',
            'terms_accepted' => true,
        ])->json('data.id');

        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/agents/{$agentId}/approve", ['payout_mode' => 'DIRECT_TO_TEACHERS'])
            ->assertOk();

        $agentToken = $this->postJson('/api/v1/auth/login', [
            'guard' => 'agent',
            'identifier' => '01022223333',
            'password' => 'AgentPass1!',
        ])->assertOk()->json('data.tokens.access_token');

        $this->withToken($agentToken)
            ->getJson('/api/v1/me/referral-info')
            ->assertOk()
            ->assertJsonPath('data.code', 'AG-0001');

        // Lookups return seeded subjects and curricula
        $this->flushHeaders();
        $this->getJson('/api/v1/lookups/subjects')
            ->assertOk()
            ->assertJsonCount(6, 'data');

        $this->getJson('/api/v1/lookups/curricula')
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }
}
