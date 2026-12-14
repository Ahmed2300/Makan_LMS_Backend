<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Shared\Support\TotpVerifier;
use Tests\TestCase;

class Phase1AdminFullControlTest extends TestCase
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

    public function test_admin_can_suspend_activate_and_toggle_teacher_visibility(): void
    {
        $adminToken = $this->adminToken();

        $teacherId = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Mr. Tarek',
            'email' => 'tarekteacher@example.com',
            'phone' => '01066667777',
            'password' => 'TeacherPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)->patchJson("/api/v1/admin/teachers/{$teacherId}/approve")->assertOk();

        // Toggle visibility off
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/teachers/{$teacherId}/visibility", ['is_public_visible' => false])
            ->assertOk()
            ->assertJsonPath('data.is_public_visible', false);

        // Suspend teacher -> blocks login & revokes tokens
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/users/teacher/{$teacherId}/suspend", ['reason' => 'Policy review'])
            ->assertOk();

        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'tarekteacher@example.com',
            'password' => 'TeacherPass1!',
        ])->assertStatus(403);

        // Reactivate teacher
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/users/teacher/{$teacherId}/activate")
            ->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'tarekteacher@example.com',
            'password' => 'TeacherPass1!',
        ])->assertOk();
    }

    public function test_admin_can_manage_subjects_curricula_parent_links_and_sequences(): void
    {
        $adminToken = $this->adminToken();

        // Subjects CRUD
        $subjectId = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/subjects', [
                'slug' => 'biology',
                'name_ar' => 'الأحياء',
                'name_en' => 'Biology',
            ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)
            ->putJson("/api/v1/admin/subjects/{$subjectId}", [
                'slug' => 'biology',
                'name_ar' => 'علم الأحياء',
                'name_en' => 'Biology',
                'is_active' => true,
            ])->assertOk()
            ->assertJsonPath('data.name_ar', 'علم الأحياء');

        $this->withToken($adminToken)->deleteJson("/api/v1/admin/subjects/{$subjectId}")->assertOk();

        // Curricula CRUD
        $currId = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/curricula', [
                'slug' => 'ib',
                'name_ar' => 'البكالوريا الدولية',
                'name_en' => 'International Baccalaureate',
            ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)->deleteJson("/api/v1/admin/curricula/{$currId}")->assertOk();

        // Parent link revoke + code sequences + paginated audit logs
        $studentCode = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Ziad',
            'grade_level' => 'Grade 7',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.student.student_code');

        $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Ziad Mom',
            'email' => 'ziadmom@example.com',
            'phone' => '01023456789',
            'password' => 'ParentPass1!',
            'student_code' => $studentCode,
            'terms_accepted' => true,
        ])->assertCreated();

        $links = $this->withToken($adminToken)->getJson('/api/v1/admin/parent-links')->assertOk()->json('data');
        $this->assertCount(1, $links);

        $this->withToken($adminToken)
            ->patchJson('/api/v1/admin/parent-links/'.$links[0]['id'].'/revoke')
            ->assertOk()
            ->assertJsonPath('data.status', 'REVOKED');

        $this->withToken($adminToken)->getJson('/api/v1/admin/code-sequences')->assertOk();
        $this->withToken($adminToken)->getJson('/api/v1/admin/audit-logs')->assertOk()->assertJsonStructure([
            'success',
            'data' => ['items', 'meta'],
        ]);

        // Spatie Roles & Permissions endpoints
        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/roles')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/permissions')
            ->assertOk()
            ->assertJsonCount(16, 'data');

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/roles', [
                'name' => 'finance_reviewer',
                'permissions' => ['admin.dashboard.view', 'admin.audit_logs.view'],
            ])->assertCreated()
            ->assertJsonPath('data.name', 'finance_reviewer');
    }
}
