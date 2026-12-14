<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Auth\Models\Admin;
use Modules\Notifications\Mail\AccountRejectedMail;
use Modules\Shared\Support\TotpVerifier;
use Tests\TestCase;

class Phase1AdminSecurityAndCaptchaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    private function adminToken(): string
    {
        $pending = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->assertOk()->json('data.pending_token');

        $totp = TotpVerifier::codeForTimestamp('JBSWY3DPEHPK3PXP', time());

        return $this->withToken($pending)
            ->postJson('/api/v1/auth/admin/2fa/verify', ['code' => $totp])
            ->assertOk()
            ->json('data.tokens.access_token');
    }

    public function test_admin_rejection_blocks_login_and_queues_eml03(): void
    {
        $adminToken = $this->adminToken();

        $agentId = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Rejected Agent',
            'email' => 'rejagent@example.com',
            'phone' => '01033334444',
            'password' => 'AgentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/agents/{$agentId}/reject", [
                'reason' => 'Incomplete business details',
            ])->assertOk()
            ->assertJsonPath('data.approval_status', 'REJECTED');

        Mail::assertQueued(AccountRejectedMail::class);

        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'guard' => 'agent',
            'identifier' => 'rejagent@example.com',
            'password' => 'AgentPass1!',
        ])->assertStatus(403);
    }

    public function test_admin_cannot_self_delete_and_can_reset_user_password(): void
    {
        $adminToken = $this->adminToken();
        $admin = Admin::query()->firstOrFail();

        $this->withToken($adminToken)
            ->deleteJson("/api/v1/admin/users/admin/{$admin->id}", ['reason' => 'Self test'])
            ->assertStatus(422);

        $studentRes = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Student Reset',
            'grade_level' => 'Grade 8',
            'password' => 'OldPass123!',
            'terms_accepted' => true,
        ])->assertCreated();

        $studentId = $studentRes->json('data.student.id');
        $studentToken = $studentRes->json('data.tokens.access_token');

        $this->withToken($adminToken)
            ->postJson("/api/v1/admin/users/student/{$studentId}/reset-password", [
                'new_password' => 'AdminReset99!',
            ])->assertOk();

        $this->withToken($studentToken)->getJson('/api/v1/me/dashboard')->assertStatus(401);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_reset_by_admin']);
    }

    public function test_captcha_middleware_validates_turnstile_when_enabled(): void
    {
        config()->set('makan.captcha.enabled', true);
        config()->set('makan.captcha.secret_key', 'test-secret');

        Http::fake([
            'challenges.cloudflare.com/*' => Http::sequence()
                ->push(['success' => false], 200)
                ->push(['success' => true], 200),
        ]);

        // Missing token -> 422
        $this->postJson('/api/v1/auth/register/student', [
            'name' => 'No Captcha',
            'grade_level' => 'Grade 5',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertStatus(422);

        // Failed remote check -> 422
        $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Bad Captcha',
            'grade_level' => 'Grade 5',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
            'captcha_token' => 'bad-token',
        ])->assertStatus(422);

        // Passed remote check -> 201
        $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Good Captcha',
            'grade_level' => 'Grade 5',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
            'captcha_token' => 'good-token',
        ])->assertCreated();
    }

    public function test_registration_requires_terms_consent_and_legal_routes_work(): void
    {
        $this->postJson('/api/v1/auth/register/student', [
            'name' => 'No Consent',
            'grade_level' => 'Grade 3',
            'password' => 'StudentPass1!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['terms_accepted']);

        $this->getJson('/api/v1/legal/terms')->assertOk()->assertJsonPath('data.slug', 'terms');
        $this->getJson('/api/v1/legal/privacy')->assertOk()->assertJsonPath('data.cookies_consent_required', true);
        $this->getJson('/api/v1/legal/unknown')->assertStatus(404);
    }
}
