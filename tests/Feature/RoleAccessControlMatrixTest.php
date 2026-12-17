<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Admin;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\ParentGuardian;
use Modules\Auth\Models\Student;
use Modules\Auth\Models\Teacher;
use Modules\Notifications\Services\InAppNotificationService;
use Modules\Shared\Enums\ApprovalStatus;
use Tests\TestCase;

class RoleAccessControlMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_unauthenticated_requests_to_protected_endpoints_return_401(): void
    {
        $endpoints = [
            '/api/v1/parent/dashboard',
            '/api/v1/parent/students',
            '/api/v1/student/dashboard',
            '/api/v1/agent/dashboard',
            '/api/v1/teacher/dashboard',
            '/api/v1/admin/dashboard/stats',
            '/api/v1/notifications',
            '/api/v1/messages/conversations',
        ];

        foreach ($endpoints as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }
    }

    public function test_role_endpoint_matrix_enforces_403_for_wrong_role_and_200_for_owner(): void
    {
        $admin = Admin::query()->firstOrFail();
        $adminToken = $admin->createToken('test-admin')->plainTextToken;

        $agent = Agent::query()->create([
            'agent_code' => 'AG-9001',
            'name' => 'Agent One',
            'email_normalized' => 'agent9001@example.com',
            'phone_e164' => '+201000009001',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
        ]);
        $agentToken = $agent->createToken('test-agent')->plainTextToken;

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T901',
            'name' => 'Teacher One',
            'email_normalized' => 'teacher901@example.com',
            'phone_e164' => '+201000009002',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
        ]);
        $teacherToken = $teacher->createToken('test-teacher')->plainTextToken;

        $parent = ParentGuardian::query()->create([
            'parent_code' => 'PAR-9001',
            'name' => 'Parent One',
            'email_normalized' => 'parent9001@example.com',
            'phone_e164' => '+201000009003',
            'password_hash' => Hash::make('Password123!'),
        ]);
        $parentToken = $parent->createToken('test-parent')->plainTextToken;

        $student = Student::query()->create([
            'student_code' => 'STD-9001',
            'name' => 'Student One',
            'grade_level' => 'الصف الثاني الثانوي',
            'birth_date' => '2008-01-01',
            'email_normalized' => 'student9001@example.com',
            'phone_e164' => '+201000009004',
            'password_hash' => Hash::make('Password123!'),
        ]);
        $studentToken = $student->createToken('test-student')->plainTextToken;

        $matrix = [
            'admin' => [$adminToken, '/api/v1/admin/dashboard/stats'],
            'agent' => [$agentToken, '/api/v1/agent/dashboard'],
            'teacher' => [$teacherToken, '/api/v1/teacher/dashboard'],
            'parent' => [$parentToken, '/api/v1/parent/dashboard'],
            'student' => [$studentToken, '/api/v1/student/dashboard'],
        ];

        foreach ($matrix as $actorRole => [$token, $ownEndpoint]) {
            $this->withToken($token)->getJson($ownEndpoint)->assertOk();

            foreach ($matrix as $targetRole => [, $targetEndpoint]) {
                if ($actorRole === $targetRole) {
                    continue;
                }

                $this->withToken($token)
                    ->getJson($targetEndpoint)
                    ->assertStatus(403)
                    ->assertJsonPath('error_code', 'ROLE_FORBIDDEN');
            }
        }

        // Messaging is restricted to parent & teacher only
        $this->withToken($adminToken)->getJson('/api/v1/messages/conversations')->assertStatus(403);
        $this->withToken($agentToken)->getJson('/api/v1/messages/conversations')->assertStatus(403);
        $this->withToken($studentToken)->getJson('/api/v1/messages/conversations')->assertStatus(403);
        $this->withToken($parentToken)->getJson('/api/v1/messages/conversations')->assertOk();
        $this->withToken($teacherToken)->getJson('/api/v1/messages/conversations')->assertOk();
    }

    public function test_ownership_prevents_parent_idor_and_scopes_notifications(): void
    {
        $admin = Admin::query()->firstOrFail();
        $adminToken = $admin->createToken('test-admin')->plainTextToken;

        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T902',
            'name' => 'Teacher Two',
            'email_normalized' => 'teacher902@example.com',
            'phone_e164' => '+201000009010',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
        ]);

        $parentA = ParentGuardian::query()->create([
            'parent_code' => 'PAR-9010',
            'name' => 'Parent A',
            'email_normalized' => 'parenta@example.com',
            'phone_e164' => '+201000009011',
            'password_hash' => Hash::make('Password123!'),
        ]);
        $parentAToken = $parentA->createToken('parent-a')->plainTextToken;

        $parentB = ParentGuardian::query()->create([
            'parent_code' => 'PAR-9011',
            'name' => 'Parent B',
            'email_normalized' => 'parentb@example.com',
            'phone_e164' => '+201000009012',
            'password_hash' => Hash::make('Password123!'),
        ]);
        $parentBToken = $parentB->createToken('parent-b')->plainTextToken;

        // Parent B creates a child
        $childRes = $this->withToken($parentBToken)->postJson('/api/v1/parent/students', [
            'name' => 'Child B',
            'birth_date' => '2014-05-01',
            'grade_level' => 'الصف الخامس الابتدائي',
            'password' => 'ChildPass123!',
        ])->assertCreated();

        $childBId = (string) $childRes->json('data.student.id');

        // Parent A cannot reset Parent B's child password
        $this->withToken($parentAToken)
            ->postJson("/api/v1/parent/students/{$childBId}/reset-password", [
                'new_password' => 'NewPass123!',
            ])
            ->assertStatus(404);

        // Parent A cannot start a conversation referencing Parent B's child
        $this->withToken($parentAToken)
            ->postJson('/api/v1/messages/conversations', [
                'teacher_id' => $teacher->id,
                'student_id' => $childBId,
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'STUDENT_NOT_OWNED');

        // Notifications are scoped by (guard, user_id)
        $notifService = app(InAppNotificationService::class);
        $adminNotif = $notifService->notify(
            recipientGuard: 'admin',
            recipientId: (string) $admin->id,
            category: 'system',
            iconType: 'shield',
            title: 'Admin Only Notice',
            body: 'Internal governance event',
        );

        $this->withToken($parentAToken)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->withToken($parentAToken)
            ->patchJson("/api/v1/notifications/{$adminNotif->id}/read")
            ->assertStatus(404);

        $this->withToken($adminToken)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);
    }
}
