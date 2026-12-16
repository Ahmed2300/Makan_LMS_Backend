<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Tests\TestCase;

class StudentAgeGateAndParentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_under_16_cannot_self_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Young Student',
            'email' => 'young@example.com',
            'phone' => '+201000000101',
            'password' => 'Password123!',
            'birth_date' => now()->subYears(16)->addDay()->toDateString(),
            'grade_level' => 'Grade 9',
            'terms_accepted' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'UNDER_16_REQUIRES_PARENT');
    }

    public function test_student_exactly_16_can_self_register(): void
    {
        $birthDate = now()->subYears(16)->toDateString();

        $response = $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Sixteen Student',
            'email' => 'sixteen@example.com',
            'phone' => '+201000000102',
            'password' => 'Password123!',
            'birth_date' => $birthDate,
            'grade_level' => 'Grade 10',
            'terms_accepted' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('students', [
            'email_normalized' => 'sixteen@example.com',
        ]);
        $student = Student::query()->where('email_normalized', 'sixteen@example.com')->firstOrFail();
        $this->assertSame($birthDate, $student->birth_date?->toDateString());
    }

    public function test_parent_can_register_under_16_child_from_dashboard(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'MK-P001',
            'name' => 'Parent One',
            'email_normalized' => 'parent1@example.com',
            'phone_e164' => '+201000000103',
            'password_hash' => Hash::make('Password123!'),
            'consent_at' => now(),
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'guard' => 'parent',
            'identifier' => 'parent1@example.com',
            'password' => 'Password123!',
        ]);
        $token = $login->json('data.tokens.access_token');

        $childBirthDate = now()->subYears(12)->toDateString();

        $response = $this->withToken($token)->postJson('/api/v1/parent/students', [
            'name' => 'Child Student',
            'birth_date' => $childBirthDate,
            'grade_level' => 'Grade 6',
            'password' => 'ChildPass123!',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.student.name', 'Child Student')
            ->assertJsonPath('data.student.grade_level', 'Grade 6')
            ->assertJsonStructure([
                'data' => [
                    'student' => ['id', 'student_code', 'name', 'birth_date', 'grade_level', 'curriculum_id'],
                    'link' => ['id', 'parent_id', 'student_id', 'status'],
                ],
            ]);

        $studentCode = $response->json('data.student.student_code');

        $childLogin = $this->postJson('/api/v1/auth/login/student-code', [
            'student_code' => $studentCode,
            'password' => 'ChildPass123!',
        ]);
        $childLogin->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_parent_creating_child_with_duplicate_email_fails_a03_uniqueness(): void
    {
        Teacher::query()->create([
            'teacher_code' => 'MK-T999',
            'name' => 'Existing Teacher',
            'email_normalized' => 'taken@example.com',
            'phone_e164' => '+201000000104',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $parent = ParentGuardian::query()->create([
            'parent_code' => 'MK-P002',
            'name' => 'Parent Two',
            'email_normalized' => 'parent2@example.com',
            'phone_e164' => '+201000000105',
            'password_hash' => Hash::make('Password123!'),
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'parent',
            'identifier' => 'parent2@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $response = $this->withToken($token)->postJson('/api/v1/parent/students', [
            'name' => 'Child Duplicate',
            'birth_date' => now()->subYears(10)->toDateString(),
            'grade_level' => 'Grade 4',
            'email' => 'taken@example.com',
            'password' => 'ChildPass123!',
        ]);

        $response->assertStatus(409);
    }

    public function test_parent_can_list_linked_children(): void
    {
        $parent = ParentGuardian::query()->create([
            'parent_code' => 'MK-P003',
            'name' => 'Parent Three',
            'email_normalized' => 'parent3@example.com',
            'phone_e164' => '+201000000106',
            'password_hash' => Hash::make('Password123!'),
            'consent_at' => now(),
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'guard' => 'parent',
            'identifier' => 'parent3@example.com',
            'password' => 'Password123!',
        ])->json('data.tokens.access_token');

        $this->withToken($token)->postJson('/api/v1/parent/students', [
            'name' => 'Listed Child',
            'birth_date' => now()->subYears(11)->toDateString(),
            'grade_level' => 'Grade 5',
            'password' => 'ChildPass123!',
        ])->assertStatus(201);

        $listResponse = $this->withToken($token)->getJson('/api/v1/parent/students');
        $listResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Listed Child');
    }
}
