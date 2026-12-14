<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;
use Modules\Admin\Models\AuditLog;
use Modules\Shared\Support\TotpVerifier;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class Phase1DirectoryAndAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    private function authenticateAdmin(): string
    {
        $pending = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->assertOk()->json('data.pending_token');

        // Pending token cannot access admin endpoints before 2FA
        $this->withToken($pending)
            ->getJson('/api/v1/admin/dashboard/stats')
            ->assertStatus(403);

        $totp = TotpVerifier::codeForTimestamp('JBSWY3DPEHPK3PXP', time());

        return $this->withToken($pending)
            ->postJson('/api/v1/auth/admin/2fa/verify', ['code' => $totp])
            ->assertOk()
            ->json('data.tokens.access_token');
    }

    public function test_visitor_directory_hides_prices_while_authenticated_users_see_pricing(): void
    {
        $adminToken = $this->authenticateAdmin();
        $subjects = Subject::query()->take(2)->pluck('id')->all();

        // Register direct teacher
        $teacherId = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Ms. Salma',
            'email' => 'salma@example.com',
            'phone' => '01012349999',
            'password' => 'TeacherPass1!',
            'subject_ids' => $subjects,
            'video_provider' => 'youtube',
            'video_url' => 'https://youtube.com/watch?v=abc123',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.id');

        // Not visible before admin approval
        $this->getJson('/api/v1/directory/teachers')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        // Admin approves teacher
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/teachers/{$teacherId}/approve")
            ->assertOk();

        // Teacher logs in & sets multi-currency pricing + account_settings JSON
        $teacherToken = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'salma@example.com',
            'password' => 'TeacherPass1!',
        ])->assertOk()->json('data.tokens.access_token');

        $this->withToken($teacherToken)
            ->postJson('/api/v1/teacher/pricing', [
                'currency' => 'EGP',
                'price_per_session' => 250,
            ])->assertCreated();

        $this->withToken($teacherToken)
            ->putJson('/api/v1/me/account-settings', [
                'account_settings' => ['theme' => 'calm_teal', 'whatsapp_alerts' => true],
            ])->assertOk()
            ->assertJsonPath('data.account_settings.theme', 'calm_teal');

        // Visitor sees teacher & subjects, NO pricing keys
        $this->flushHeaders();
        $guestRes = $this->getJson('/api/v1/directory/teachers')->assertOk();
        $guestItem = $guestRes->json('data.items.0');
        $this->assertTrue($guestItem['price_hidden_for_visitor']);
        $this->assertArrayNotHasKey('pricing', $guestItem);
        $this->assertArrayNotHasKey('price_per_session', $guestItem);
        $this->assertCount(2, $guestItem['subjects']);

        // Logged-in student sees pricing
        $studentToken = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Ali',
            'grade_level' => 'Prep 2',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.tokens.access_token');

        $authRes = $this->withToken($studentToken)->getJson('/api/v1/directory/teachers')->assertOk();
        $authItem = $authRes->json('data.items.0');
        $this->assertFalse($authItem['price_hidden_for_visitor']);
        $this->assertArrayHasKey('pricing', $authItem);
        $this->assertSame('EGP', $authItem['pricing'][0]['currency']);

        // Admin soft-deletes teacher -> immediately hidden & token revoked
        $this->withToken($adminToken)
            ->deleteJson("/api/v1/admin/users/teacher/{$teacherId}", [
                'reason' => 'Requested account closure',
            ])->assertOk();

        $this->flushHeaders();
        $this->getJson('/api/v1/directory/teachers')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withToken($teacherToken)->getJson('/api/v1/me/dashboard')->assertStatus(401);
    }

    public function test_admin_updates_platform_settings_and_audit_logs_are_immutable(): void
    {
        $adminToken = $this->authenticateAdmin();

        $this->withToken($adminToken)
            ->putJson('/api/v1/admin/settings', [
                'key' => 'commissions.rules',
                'category' => 'commissions',
                'value_json' => ['direct_rate_pct' => 20],
                'is_public' => false,
            ])->assertOk()
            ->assertJsonPath('data.value_json.direct_rate_pct', 20);

        $this->assertDatabaseHas('audit_logs', ['action' => 'platform_settings.updated']);

        $publicSettings = $this->getJson('/api/v1/public/settings')
            ->assertOk()
            ->json('data');

        $this->assertArrayNotHasKey('commissions.rules', $publicSettings);
        $this->assertSame('01111134174', $publicSettings['ops_and_legal.defaults']['instapay_number']);

        $this->getJson('/api/v1/legal/privacy')
            ->assertOk()
            ->assertJsonPath('data.law_reference', 'Egyptian Data Protection Law 151/2020');

        $log = AuditLog::query()->firstOrFail();
        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_admin_idle_timeout_referral_validation_and_token_refresh(): void
    {
        $adminToken = $this->authenticateAdmin();

        // Simulate 31 minutes of admin inactivity -> 401 session lock
        $pat = PersonalAccessToken::findToken($adminToken);
        $pat->forceFill(['last_used_at' => now()->subMinutes(31)])->save();

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/dashboard/stats')
            ->assertStatus(401);

        // Register & refresh student token + logout
        $studentRes = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Mariam',
            'grade_level' => 'Secondary 1',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertCreated();

        $refresh = $studentRes->json('data.tokens.refresh_token');
        $newAccess = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $refresh])
            ->assertOk()
            ->json('data.access_token');

        $this->withToken($newAccess)->getJson('/api/v1/me/dashboard')->assertOk();
        $this->withToken($newAccess)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($newAccess)->getJson('/api/v1/me/dashboard')->assertStatus(401);

        // Register & approve teacher then validate referral endpoint
        $admin2 = $this->authenticateAdmin();
        $teacherRes = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Mr. Kareem',
            'email' => 'kareem@example.com',
            'phone' => '01044445555',
            'password' => 'TeacherPass1!',
            'terms_accepted' => true,
        ])->assertCreated();

        $teacherCode = $teacherRes->json('data.teacher_code');
        $this->getJson("/api/v1/referrals/validate/{$teacherCode}")
            ->assertOk()
            ->assertJsonPath('data.type', 'teacher');
    }
}
