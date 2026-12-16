<?php

declare(strict_types=1);

namespace Tests\Feature\Teachers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\Subject;
use Tests\TestCase;

class TeacherProfileManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_save_profile_draft_with_curricula_stages_and_experience(): void
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T101',
            'name' => 'Draft Teacher',
            'email_normalized' => 'draft.teacher@example.com',
            'phone_e164' => '+201000000201',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::PendingApproval,
            'is_public_visible' => false,
            'consent_at' => now(),
        ]);

        $subject = Subject::query()->create([
            'name_ar' => 'رياضيات',
            'name_en' => 'Mathematics',
            'slug' => 'mathematics',
        ]);

        $curriculum = Curriculum::query()->create([
            'name_ar' => 'المنهج المصري',
            'name_en' => 'Egyptian National',
            'slug' => 'egyptian-national',
            'country_code' => 'EG',
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'draft.teacher@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $response = $this->withToken($token)->putJson('/api/v1/teacher/profile', [
            'name' => 'Draft Teacher Updated',
            'specialty' => 'Algebra & Calculus',
            'bio' => 'Experienced math teacher.',
            'years_of_experience' => 7,
            'stages' => ['preparatory', 'secondary'],
            'teaching_languages' => ['ar', 'en'],
            'subject_ids' => [$subject->id],
            'curriculum_ids' => [$curriculum->id],
            'submit_for_review' => false,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.years_of_experience', 7)
            ->assertJsonPath('data.stages', ['preparatory', 'secondary'])
            ->assertJsonPath('data.teaching_languages', ['ar', 'en']);

        $this->assertDatabaseHas('teacher_curricula', [
            'teacher_id' => $teacher->id,
            'curriculum_id' => $curriculum->id,
        ]);
    }

    public function test_teacher_can_submit_profile_for_review_and_enqueue_approval(): void
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T102',
            'name' => 'Review Teacher',
            'email_normalized' => 'review.teacher@example.com',
            'phone_e164' => '+201000000202',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::PendingApproval,
            'is_public_visible' => false,
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'review.teacher@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $response = $this->withToken($token)->putJson('/api/v1/teacher/profile', [
            'name' => 'Review Teacher',
            'bio' => 'Ready for review.',
            'submit_for_review' => true,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('approval_requests', [
            'target_type' => 'teacher',
            'target_id' => $teacher->id,
        ]);
    }

    public function test_teacher_can_upload_avatar_and_cover_images(): void
    {
        Storage::fake('public');

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T103',
            'name' => 'Media Teacher',
            'email_normalized' => 'media.teacher@example.com',
            'phone_e164' => '+201000000203',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'media.teacher@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $avatarResponse = $this->withToken($token)->postJson('/api/v1/teacher/profile/avatar', [
            'file' => UploadedFile::fake()->image('avatar.jpg', 400, 400),
        ]);
        $avatarResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['avatar_url']]);

        $coverResponse = $this->withToken($token)->postJson('/api/v1/teacher/profile/cover', [
            'file' => UploadedFile::fake()->image('cover.png', 1200, 400),
        ]);
        $coverResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['cover_url']]);
    }

    public function test_teacher_can_manage_multi_currency_pricing_egp_and_sar(): void
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T104',
            'name' => 'Pricing Teacher',
            'email_normalized' => 'pricing.teacher@example.com',
            'phone_e164' => '+201000000204',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'pricing.teacher@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $egpResponse = $this->withToken($token)->postJson('/api/v1/teacher/pricing', [
            'currency' => 'EGP',
            'price_per_session' => 250,
        ]);
        $egpResponse->assertStatus(201)->assertJsonPath('success', true);

        $sarResponse = $this->withToken($token)->postJson('/api/v1/teacher/pricing', [
            'currency' => 'SAR',
            'price_per_session' => 45,
        ]);
        $sarResponse->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('teacher_pricing', [
            'teacher_id' => $teacher->id,
            'currency' => 'EGP',
        ]);
        $this->assertDatabaseHas('teacher_pricing', [
            'teacher_id' => $teacher->id,
            'currency' => 'SAR',
        ]);
    }
}
