<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Phase1NotificationsMessagingAndAdminTest extends TestCase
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
        return $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@makanedu.com',
            'password' => 'Admin@2026!',
        ])->assertOk()->json('data.tokens.access_token');
    }

    public function test_admin_can_list_and_create_admins_with_uniqueness_check(): void
    {
        $adminToken = $this->adminToken();

        $this->withToken($adminToken)
            ->getJson('/api/v1/admin/admins')
            ->assertOk()
            ->assertJsonPath('data.0.email_normalized', 'admin@makanedu.com');

        $created = $this->withToken($adminToken)
            ->postJson('/api/v1/admin/admins', [
                'name' => 'Moderator Mona',
                'email' => 'mona.admin@makanedu.com',
                'phone' => '01099887766',
                'password' => 'AdminPass1!',
                'rbac_role' => 'moderator',
            ])
            ->assertCreated()
            ->assertJsonPath('data.email_normalized', 'mona.admin@makanedu.com')
            ->assertJsonPath('data.rbac_role', 'moderator');

        $this->assertNotEmpty($created->json('data.id'));

        // A-03: Duplicate email across guards returns 409
        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/admins', [
                'name' => 'Duplicate Mona',
                'email' => 'mona.admin@makanedu.com',
                'phone' => '01099887755',
                'password' => 'AdminPass1!',
            ])
            ->assertStatus(409);

        // New admin can log in directly
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'mona.admin@makanedu.com',
            'password' => 'AdminPass1!',
        ])->assertOk()->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);
    }

    public function test_in_app_notifications_are_created_on_registration_and_approval_and_readable(): void
    {
        $adminToken = $this->adminToken();

        $agentId = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Nour Academy',
            'email' => 'nour.agent@example.com',
            'phone' => '01011223344',
            'password' => 'AgentPass1!',
            'expected_teachers_count' => 10,
            'terms_accepted' => true,
        ])->assertCreated()->json('data.id');

        // Admin should receive an approvals notification
        $notifRes = $this->withToken($adminToken)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertGreaterThanOrEqual(1, $notifRes->json('data.unread_count'));
        $firstNotifId = $notifRes->json('data.items.0.id');
        $this->assertNotEmpty($firstNotifId);

        // Realtime pulse includes unread counts and notifications
        $this->withToken($adminToken)
            ->getJson('/api/v1/realtime/pulse')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['server_time', 'unread_notifications_count', 'unread_messages_count', 'new_notifications'],
            ]);

        // Mark single notification as read
        $this->withToken($adminToken)
            ->patchJson("/api/v1/notifications/{$firstNotifId}/read")
            ->assertOk();

        // Approve agent -> agent gets notification
        $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/agents/{$agentId}/approve", [
                'payout_mode' => 'DIRECT_TO_TEACHERS',
            ])
            ->assertOk();

        $agentToken = $this->postJson('/api/v1/auth/login', [
            'guard' => 'agent',
            'identifier' => 'nour.agent@example.com',
            'password' => 'AgentPass1!',
        ])->assertOk()->json('data.tokens.access_token');

        $agentNotifs = $this->withToken($agentToken)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertGreaterThanOrEqual(1, $agentNotifs->json('data.unread_count'));

        $this->withToken($agentToken)
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk();

        $this->withToken($agentToken)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_parent_teacher_messaging_isolation_and_teacher_dashboard_students(): void
    {
        $adminToken = $this->adminToken();

        // Register & approve agent first (BR-ONB-AGT)
        $agentReg = $this->postJson('/api/v1/auth/register/agent', [
            'name' => 'Test Agent',
            'email' => 'agent.msg@example.com',
            'phone' => '01099112233',
            'password' => 'AgentPass1!',
            'expected_teachers_count' => 5,
            'terms_accepted' => true,
        ])->assertCreated();

        $agentId = $agentReg->json('data.id');

        $agentApprove = $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/agents/{$agentId}/approve", [
                'payout_mode' => 'DIRECT_TO_TEACHERS',
            ])
            ->assertOk();

        $agentCode = $agentApprove->json('data.agent_code');

        // Register & approve teacher under agent referral
        $teacherReg = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Mr. Ahmed',
            'email' => 'ahmed.teacher@example.com',
            'phone' => '01055443322',
            'password' => 'TeacherPass1!',
            'referral_code' => $agentCode,
            'terms_accepted' => true,
        ])->assertCreated();

        $teacherId = $teacherReg->json('data.id');

        $teacherApprove = $this->withToken($adminToken)
            ->patchJson("/api/v1/admin/teachers/{$teacherId}/approve")
            ->assertOk();

        $teacherCode = $teacherApprove->json('data.teacher_code');

        // Register student under teacher referral so teacher dashboard has a student
        $this->postJson('/api/v1/auth/register/student', [
            'name' => 'Omar Student',
            'email' => 'omar.student@example.com',
            'phone' => '01077889900',
            'password' => 'StudentPass1!',
            'birth_date' => '2007-05-01',
            'grade_level' => 'الصف الثاني الثانوي',
            'referral_code' => $teacherCode,
            'terms_accepted' => true,
        ])->assertCreated();

        // Register parent 1 & parent 2
        $parent1Token = $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Parent One',
            'email' => 'parent1@example.com',
            'phone' => '01022334455',
            'password' => 'ParentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.tokens.access_token');

        $parent2Token = $this->postJson('/api/v1/auth/register/parent', [
            'name' => 'Parent Two',
            'email' => 'parent2@example.com',
            'phone' => '01033445566',
            'password' => 'ParentPass1!',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.tokens.access_token');

        // Parent 1 starts conversation with teacher
        $convRes = $this->withToken($parent1Token)
            ->postJson('/api/v1/messages/conversations', [
                'teacher_id' => $teacherId,
                'initial_message' => 'السلام عليكم يا أستاذ أحمد',
            ])
            ->assertCreated();

        $convId = $convRes->json('data.id');
        $this->assertNotEmpty($convId);

        // Parent 2 cannot view or message Parent 1's conversation
        $this->withToken($parent2Token)
            ->getJson("/api/v1/messages/conversations/{$convId}")
            ->assertStatus(403);

        $this->withToken($parent2Token)
            ->postJson("/api/v1/messages/conversations/{$convId}/messages", [
                'body' => 'Unauthorized message',
            ])
            ->assertStatus(403);

        // Teacher logs in, views dashboard (including students), and replies
        $teacherToken = $this->postJson('/api/v1/auth/login', [
            'guard' => 'teacher',
            'identifier' => 'ahmed.teacher@example.com',
            'password' => 'TeacherPass1!',
        ])->assertOk()->json('data.tokens.access_token');

        $this->withToken($teacherToken)
            ->getJson('/api/v1/me/dashboard')
            ->assertOk()
            ->assertJsonPath('data.email', 'ahmed.teacher@example.com')
            ->assertJsonPath('data.phone', '+201055443322')
            ->assertJsonCount(1, 'data.students');

        $this->withToken($teacherToken)
            ->postJson("/api/v1/messages/conversations/{$convId}/messages", [
                'body' => 'وعليكم السلام أهلاً بحضرتك',
            ])
            ->assertCreated();

        // Parent 1 receives an unread message notification
        $parentNotifs = $this->withToken($parent1Token)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $this->assertGreaterThanOrEqual(1, $parentNotifs->json('data.unread_count'));
    }
}
