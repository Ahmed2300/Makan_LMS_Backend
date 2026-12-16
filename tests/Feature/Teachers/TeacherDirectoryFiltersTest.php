<?php

declare(strict_types=1);

namespace Tests\Feature\Teachers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Modules\StudentsAndParents\Models\Curriculum;
use Modules\Teachers\Models\Subject;
use Modules\Teachers\Models\TeacherPricing;
use Tests\TestCase;

class TeacherDirectoryFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_hides_pending_or_invisible_teachers_and_shows_approved_visible_teachers(): void
    {
        Teacher::query()->create([
            'teacher_code' => 'MK-T201',
            'name' => 'Visible Active Teacher',
            'email_normalized' => 'visible.active@example.com',
            'phone_e164' => '+201000000301',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        Teacher::query()->create([
            'teacher_code' => 'MK-T202',
            'name' => 'Pending Teacher',
            'email_normalized' => 'pending.hidden@example.com',
            'phone_e164' => '+201000000302',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::PendingApproval,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        Teacher::query()->create([
            'teacher_code' => 'MK-T203',
            'name' => 'Invisible Active Teacher',
            'email_normalized' => 'invisible.active@example.com',
            'phone_e164' => '+201000000303',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => false,
            'consent_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/directory/teachers');
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.teacher_code', 'MK-T201');
    }

    public function test_directory_filters_by_subject_curriculum_stage_language_and_search(): void
    {
        $subject = Subject::query()->create([
            'name_ar' => 'فيزياء',
            'name_en' => 'Physics',
            'slug' => 'physics',
        ]);

        $curriculum = Curriculum::query()->create([
            'name_ar' => 'الدبلومة الأمريكية',
            'name_en' => 'American Diploma',
            'slug' => 'american-diploma',
            'country_code' => 'US',
        ]);

        $matchingTeacher = Teacher::query()->create([
            'teacher_code' => 'MK-T204',
            'name' => 'Dr. Ahmed Physics',
            'email_normalized' => 'ahmed.physics@example.com',
            'phone_e164' => '+201000000304',
            'password_hash' => Hash::make('Password123!'),
            'years_of_experience' => 10,
            'stages' => ['secondary'],
            'teaching_languages' => ['en', 'ar'],
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);
        $matchingTeacher->subjects()->attach($subject->id, ['id' => (string) Str::uuid(), 'created_at' => now()]);
        $matchingTeacher->curricula()->attach($curriculum->id, ['id' => (string) Str::uuid(), 'created_at' => now()]);

        Teacher::query()->create([
            'teacher_code' => 'MK-T205',
            'name' => 'Other Teacher',
            'email_normalized' => 'other.teacher@example.com',
            'phone_e164' => '+201000000305',
            'password_hash' => Hash::make('Password123!'),
            'years_of_experience' => 2,
            'stages' => ['primary'],
            'teaching_languages' => ['fr'],
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/directory/teachers?subject=physics&curriculum=american-diploma&stage=secondary&language=en&q=Ahmed&sort=experience');
        $response->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.teacher_code', 'MK-T204');
    }

    public function test_directory_strips_pricing_for_visitors_and_includes_pricing_for_authenticated_users(): void
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T206',
            'name' => 'Priced Teacher',
            'email_normalized' => 'priced.teacher@example.com',
            'phone_e164' => '+201000000306',
            'password_hash' => Hash::make('Password123!'),
            'price_per_session' => 300,
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);
        TeacherPricing::query()->create([
            'teacher_id' => $teacher->id,
            'currency' => 'EGP',
            'price_per_session' => 300,
        ]);

        $visitorList = $this->getJson('/api/v1/directory/teachers');
        $visitorList->assertStatus(200)
            ->assertJsonPath('data.items.0.price_hidden_for_visitor', true)
            ->assertJsonMissingPath('data.items.0.pricing')
            ->assertJsonMissingPath('data.items.0.price_per_session');

        Student::query()->create([
            'student_code' => 'STD-9001',
            'name' => 'Auth Student',
            'grade_level' => 'Grade 11',
            'email_normalized' => 'auth.student@example.com',
            'phone_e164' => '+201000000307',
            'password_hash' => Hash::make('Password123!'),
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'student',
            'identifier' => 'auth.student@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $authDetail = $this->withToken($token)->getJson('/api/v1/directory/teachers/MK-T206');
        $authDetail->assertStatus(200)
            ->assertJsonPath('data.price_hidden_for_visitor', false)
            ->assertJsonCount(1, 'data.pricing');
    }

    public function test_directory_treats_invalid_bearer_token_as_visitor_without_leaking_prices(): void
    {
        Teacher::query()->create([
            'teacher_code' => 'MK-T207',
            'name' => 'Token Test Teacher',
            'email_normalized' => 'tokentest.teacher@example.com',
            'phone_e164' => '+201000000308',
            'password_hash' => Hash::make('Password123!'),
            'price_per_session' => 200,
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $response = $this->withToken('invalid.jwt.token')->getJson('/api/v1/directory/teachers/MK-T207');
        $response->assertStatus(200)
            ->assertJsonPath('data.price_hidden_for_visitor', true)
            ->assertJsonMissingPath('data.pricing')
            ->assertJsonMissingPath('data.price_per_session');
    }

    public function test_auth_me_returns_current_guard_and_user_profile(): void
    {
        $student = Student::query()->create([
            'student_code' => 'STD-9002',
            'name' => 'Me Student',
            'grade_level' => 'Grade 12',
            'email_normalized' => 'me.student@example.com',
            'phone_e164' => '+201000000309',
            'password_hash' => Hash::make('Password123!'),
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'student',
            'identifier' => 'me.student@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $response = $this->withToken($token)->getJson('/api/v1/auth/me');
        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.guard', 'student')
            ->assertJsonPath('data.user.id', $student->id)
            ->assertJsonPath('data.user.student_code', 'STD-9002');
    }
}
