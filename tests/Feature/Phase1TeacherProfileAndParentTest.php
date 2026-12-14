<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Shared\Support\TotpVerifier;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class Phase1TeacherProfileAndParentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    public function test_teacher_profile_syncs_multiple_subjects_validates_video_and_manages_pricing(): void
    {
        $pending = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->json('data.pending_token');
        $totp = TotpVerifier::codeForTimestamp('JBSWY3DPEHPK3PXP', time());
        $adminToken = $this->withToken($pending)
            ->postJson('/api/v1/auth/admin/2fa/verify', ['code' => $totp])
            ->json('data.tokens.access_token');

        $teacherId = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Dr. Mona',
            'email' => 'mona@example.com',
            'phone' => '01088887777',
            'password' => 'TeacherPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.id');

        $this->withToken($adminToken)->patchJson("/api/v1/admin/teachers/{$teacherId}/approve")->assertOk();

        $teacherToken = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'mona@example.com',
            'password' => 'TeacherPass1!',
        ])->assertOk()->json('data.tokens.access_token');

        // Rejects s3 video upload in Phase 1 (OQ-12)
        $this->withToken($teacherToken)
            ->putJson('/api/v1/teacher/profile', [
                'video_provider' => 's3',
                'video_url' => 'https://s3.example.com/video.mp4',
            ])->assertStatus(422);

        $mathId = Subject::query()->where('slug', 'math')->value('id');
        $physicsId = Subject::query()->where('slug', 'physics')->value('id');

        $this->withToken($teacherToken)
            ->putJson('/api/v1/teacher/profile', [
                'specialty' => 'STEM Expert',
                'bio' => '10 years experience',
                'subject_ids' => [$mathId, $physicsId],
                'video_provider' => 'vimeo',
                'video_url' => 'https://vimeo.com/12345678',
            ])->assertOk()
            ->assertJsonCount(2, 'data.subjects')
            ->assertJsonPath('data.intro_video.provider', 'vimeo');

        // Add & delete multi-currency pricing
        $pricingId = $this->withToken($teacherToken)
            ->postJson('/api/v1/teacher/pricing', ['currency' => 'SAR', 'price_per_session' => 95])
            ->assertCreated()
            ->json('data.id');

        // Directory search filter by subject & query
        $this->flushHeaders();
        $this->getJson('/api/v1/directory/teachers?subject=physics&q=Mona')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');

        $this->getJson('/api/v1/directory/teachers/MK-T001')
            ->assertOk()
            ->assertJsonPath('data.teacher_code', 'MK-T001')
            ->assertJsonPath('data.price_hidden_for_visitor', true);

        $this->withToken($teacherToken)
            ->deleteJson("/api/v1/teacher/pricing/{$pricingId}")
            ->assertOk();
    }

    public function test_parent_cannot_reset_unlinked_student_and_guards_are_isolated(): void
    {
        $studentA = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Student A',
            'grade_level' => 'Grade 4',
            'password' => 'StudentPass1!',
            'terms_accepted' => true,
        ])->assertCreated();

        $parentToken = $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Parent B',
            'email' => 'parentb@example.com',
            'phone' => '01099990000',
            'password' => 'ParentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.tokens.access_token');

        // Parent B tries to reset unlinked Student A's password -> 404
        $studentAId = $studentA->json('data.student.id');
        $this->withToken($parentToken)
            ->postJson("/api/v1/parent/students/{$studentAId}/reset-password", [
                'new_password' => 'HackPass99!',
            ])->assertStatus(404);

        // Linking non-existent student code -> 404
        $this->withToken($parentToken)
            ->postJson('/api/v1/parent/link-student', ['student_code' => 'STD-9999'])
            ->assertStatus(404);

        // Parent cannot access teacher-only or admin-only routes
        $this->withToken($parentToken)->getJson('/api/v1/teacher/profile')->assertStatus(401);
        $this->withToken($parentToken)->getJson('/api/v1/admin/dashboard/stats')->assertStatus(401);
    }
}
