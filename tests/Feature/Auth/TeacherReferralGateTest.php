<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Agent;
use Modules\Auth\Models\Teacher;
use Modules\Shared\Enums\ApprovalStatus;
use Tests\TestCase;

class TeacherReferralGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_registration_fails_without_referral_code_when_gate_enabled(): void
    {
        $response = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Teacher One',
            'email' => 'teacher1@example.com',
            'phone' => '+201000000011',
            'password' => 'Password123!',
            'terms_accepted' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'AGENT_REFERRAL_REQUIRED');
    }

    public function test_teacher_registration_fails_with_pending_or_suspended_agent_code(): void
    {
        $pendingAgent = Agent::query()->create([
            'agent_code' => 'AG-001',
            'name' => 'Pending Agent',
            'email_normalized' => 'pending.agent@example.com',
            'phone_e164' => '+201000000012',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::PendingApproval,
            'consent_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Teacher Two',
            'email' => 'teacher2@example.com',
            'phone' => '+201000000013',
            'password' => 'Password123!',
            'referral_code' => $pendingAgent->agent_code,
            'terms_accepted' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_AGENT_REFERRAL');
    }

    public function test_teacher_registration_fails_with_teacher_referral_code(): void
    {
        $teacher = Teacher::query()->create([
            'teacher_code' => 'MK-T001',
            'name' => 'Existing Teacher',
            'email_normalized' => 'existing.teacher@example.com',
            'phone_e164' => '+201000000014',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'is_public_visible' => true,
            'consent_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Teacher Three',
            'email' => 'teacher3@example.com',
            'phone' => '+201000000015',
            'password' => 'Password123!',
            'referral_code' => $teacher->teacher_code,
            'terms_accepted' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error_code', 'INVALID_AGENT_REFERRAL');
    }

    public function test_teacher_registration_succeeds_with_active_agent_referral_code_and_returns_tokens(): void
    {
        $activeAgent = Agent::query()->create([
            'agent_code' => 'AG-002',
            'name' => 'Active Agent',
            'email_normalized' => 'active.agent@example.com',
            'phone_e164' => '+201000000016',
            'password_hash' => Hash::make('Password123!'),
            'approval_status' => ApprovalStatus::Active,
            'consent_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/register/teacher', [
            'name' => 'Teacher Four',
            'email' => 'teacher4@example.com',
            'phone' => '+201000000017',
            'password' => 'Password123!',
            'referral_code' => $activeAgent->agent_code,
            'terms_accepted' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.agent_id', $activeAgent->id)
            ->assertJsonPath('data.approval_status', ApprovalStatus::PendingApproval->value)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'teacher_code',
                    'approval_status',
                    'agent_id',
                    'subjects',
                    'tokens' => ['access_token', 'refresh_token'],
                ],
            ]);

        $this->assertStringStartsWith('AG002-T', (string) $response->json('data.teacher_code'));
    }
}
