<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Notifications\Mail\AccountApprovedMail;
use Modules\Notifications\Mail\SecurityAlertMail;
use Modules\Notifications\Mail\VerifyEmailMail;
use Modules\Referrals\Models\CodeSequence;
use Modules\Shared\Contracts\CodeGeneratorContract;
use Modules\Shared\Support\TotpVerifier;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class Phase1AuthAndA03Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    public function test_agent_registers_as_pending_and_blocks_login_until_admin_approves(): void
    {
        $res = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Cairo Academy',
            'email' => 'Academy.Owner+test@gmail.com',
            'phone' => '01011112222',
            'password' => 'SecretPass123!',
            'payout_mode' => 'VIA_AGENT',
            'expected_teachers_count' => 15,
            'terms_accepted' => true,
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.approval_status', 'PENDING_APPROVAL');

        Mail::assertQueued(VerifyEmailMail::class);

        $agent = Agent::query()->firstOrFail();
        $this->assertNotNull($agent->consent_at);
        $this->assertSame('academyowner@gmail.com', $agent->email_normalized);
        $this->assertSame('+201011112222', $agent->phone_e164);

        // Login blocked while PENDING_APPROVAL
        $this->postJson('/api/v1/auth/login', [
            'guard' => 'agent',
            'identifier' => 'academyowner@gmail.com',
            'password' => 'SecretPass123!',
        ])->assertStatus(403)
            ->assertJsonPath('approval_status', 'PENDING_APPROVAL');
    }

    public function test_a03_blocks_duplicate_email_or_phone_across_different_guards(): void
    {
        $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Agent One',
            'email' => 'omar.ali@gmail.com',
            'phone' => '01099887766',
            'password' => 'SecretPass123!',
            'terms_accepted' => true,
        ])->assertCreated();

        // Attempt teacher signup with Gmail dot+alias trick
        $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Omar Teacher',
            'email' => 'o.marali+work@googlemail.com',
            'phone' => '01122334455',
            'password' => 'SecretPass123!',
            'terms_accepted' => true,
        ])->assertStatus(409);

        // Attempt parent signup with same phone in international format
        $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Omar Parent',
            'email' => 'different@example.com',
            'phone' => '+201099887766',
            'password' => 'SecretPass123!',
            'terms_accepted' => true,
        ])->assertStatus(409);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.a03_duplicate_attempt']);
        Mail::assertQueued(SecurityAlertMail::class);
    }

    public function test_teacher_registers_via_approved_agent_and_teaches_multiple_subjects(): void
    {
        // Admin login + 2FA
        $adminLogin = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->assertOk();

        $pendingToken = $adminLogin->json('data.pending_token');
        $totp = TotpVerifier::codeForTimestamp('JBSWY3DPEHPK3PXP', time());

        $adminToken = $this->withToken($pendingToken)
            ->postJson('/api/v1/auth/admin/2fa/verify', ['code' => $totp])
            ->assertOk()
            ->json('data.tokens.access_token');

        // Register & approve agent
        $agentId = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Delta Academy',
            'email' => 'delta@example.com',
            'phone' => '01055556666',
            'password' => 'SecretPass123!',
            'terms_accepted' => true,
        ])->json('data.id');

        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/agents/{$agentId}/approve", ['payout_mode' => 'VIA_AGENT'])
            ->assertOk()
            ->assertJsonPath('data.agent_code', 'AG-0001');

        Mail::assertQueued(AccountApprovedMail::class);

        $subjectIds = Subject::query()->take(2)->pluck('id')->all();

        $teacherRes = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Mr. Hossam',
            'email' => 'hossam@example.com',
            'phone' => '01233334444',
            'password' => 'SecretPass123!',
            'referral_code' => 'AG-0001',
            'subject_ids' => $subjectIds,
            'video_provider' => 'youtube',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'terms_accepted' => true,
        ])->assertCreated()
            ->assertJsonPath('data.teacher_code', 'AG0001-T001')
            ->assertJsonPath('data.agent_id', $agentId);

        $teacher = Teacher::query()->findOrFail($teacherRes->json('data.id'));
        $this->assertCount(2, $teacher->subjects);
    }

    public function test_student_code_login_lockout_and_parent_password_reset_revokes_tokens(): void
    {
        $studentRes = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Youssef Tarek',
            'grade_level' => 'Primary 5',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertCreated();

        $studentCode = $studentRes->json('data.student.student_code');
        $studentId = $studentRes->json('data.student.id');
        $studentToken = $studentRes->json('data.tokens.access_token');

        $this->assertSame('STD-0001', $studentCode);

        // Parent registers and links child
        $parentToken = $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Tarek Father',
            'email' => 'tarek@example.com',
            'phone' => '01077778888',
            'password' => 'ParentPass1!',
            'student_code' => $studentCode,
            'terms_accepted' => true,
        ])->assertCreated()
            ->json('data.tokens.access_token');

        // Parent resets student password -> revokes old student token
        $this->withToken($parentToken)
            ->postJson("/api/v1/parent/students/{$studentId}/reset-password", [
                'new_password' => 'NewStudentPass9!',
            ])
            ->assertOk()
            ->assertJsonPath('data.must_change_password', true);

        $this->withToken($studentToken)->getJson('/api/v1/me/dashboard')->assertStatus(401);

        // 5 failed login attempts trigger 423 Locked + audit + EML-05
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login/student-code', [
                'student_code' => $studentCode,
                'password' => 'WrongPassword',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login/student-code', [
            'student_code' => $studentCode,
            'password' => 'NewStudentPass9!',
        ])->assertStatus(423);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.lockout_triggered']);
    }

    public function test_code_sequences_expand_seamlessly_past_9999(): void
    {
        /** @var CodeGeneratorContract $generator */
        $generator = app(CodeGeneratorContract::class);

        CodeSequence::query()->create([
            'scope_key' => 'test:expansion',
            'prefix' => 'STD-',
            'last_value' => 9998,
            'min_padding' => 4,
        ]);

        $this->assertSame('STD-9999', $generator->nextCode('test:expansion', 'STD-', 4));
        $this->assertSame('STD-10000', $generator->nextCode('test:expansion', 'STD-', 4));
    }
}
