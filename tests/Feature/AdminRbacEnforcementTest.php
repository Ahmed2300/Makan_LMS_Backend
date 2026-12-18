<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Models\Admin;
use Tests\TestCase;

class AdminRbacEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_support_agent_created_via_role_field_is_enforced_with_403_outside_permissions(): void
    {
        $superAdmin = Admin::query()->firstOrFail();
        $superToken = $superAdmin->createToken('super-token')->plainTextToken;

        $createRes = $this->withToken($superToken)->postJson('/api/v1/admin/admins', [
            'name' => 'Support Agent One',
            'email' => 'support1@example.com',
            'phone' => '+201077770001',
            'password' => 'Secret#2026!',
            'role' => 'support_agent',
        ])->assertStatus(201);

        $createRes->assertJsonPath('data.rbac_role', 'support_agent');

        $subAdmin = Admin::query()->findOrFail($createRes->json('data.id'));
        $subToken = $subAdmin->createToken('sub-token')->plainTextToken;

        // Allowed for support_agent
        $this->withToken($subToken)->getJson('/api/v1/admin/dashboard/stats')->assertStatus(200);
        $this->withToken($subToken)->getJson('/api/v1/admin/users')->assertStatus(200);
        $this->withToken($subToken)->getJson('/api/v1/admin/approvals')->assertStatus(200);

        // Forbidden for support_agent
        $this->withToken($subToken)->getJson('/api/v1/admin/settings')->assertStatus(403);
        $this->withToken($subToken)->putJson('/api/v1/admin/settings', [])->assertStatus(403);
        $this->withToken($subToken)->getJson('/api/v1/admin/admins')->assertStatus(403);
        $this->withToken($subToken)->postJson('/api/v1/admin/admins', [])->assertStatus(403);
        $this->withToken($subToken)->getJson('/api/v1/admin/audit-logs')->assertStatus(403);
        $this->withToken($subToken)->getJson('/api/v1/admin/roles')->assertStatus(403);
    }

    public function test_role_change_takes_effect_immediately_and_last_super_admin_cannot_be_demoted(): void
    {
        $superAdmin = Admin::query()->firstOrFail();
        $superToken = $superAdmin->createToken('super-token')->plainTextToken;

        // Cannot demote the last active super_admin
        $this->withToken($superToken)->patchJson("/api/v1/admin/admins/{$superAdmin->id}/roles", [
            'roles' => ['support_agent'],
        ])->assertStatus(422);

        // Create an operations_manager
        $createRes = $this->withToken($superToken)->postJson('/api/v1/admin/admins', [
            'name' => 'Ops Manager',
            'email' => 'ops1@example.com',
            'phone' => '+201077770002',
            'password' => 'Secret#2026!',
            'rbac_role' => 'operations_manager',
        ])->assertStatus(201);

        $opsAdmin = Admin::query()->findOrFail($createRes->json('data.id'));
        $opsToken = $opsAdmin->createToken('ops-token')->plainTextToken;

        // operations_manager has admin.catalog.manage (200) but NOT admin.settings.view (403)
        $this->withToken($opsToken)->getJson('/api/v1/admin/subjects')->assertStatus(200);
        $this->withToken($opsToken)->getJson('/api/v1/admin/settings')->assertStatus(403);

        // Demote to support_agent -> takes effect immediately (catalog now 403)
        $this->withToken($superToken)->patchJson("/api/v1/admin/admins/{$opsAdmin->id}/roles", [
            'roles' => ['support_agent'],
        ])->assertStatus(200);

        $opsAdmin->refresh();
        $this->assertSame('support_agent', $opsAdmin->rbac_role);
        $this->withToken($opsToken)->getJson('/api/v1/admin/subjects')->assertStatus(403);
    }
}
