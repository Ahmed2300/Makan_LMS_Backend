<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Models\Admin;
use Modules\Shared\Support\TotpVerifier;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPasswordResetHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminWithRole(string $email, string $phone, string $roleName, array $permissions = []): Admin
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName, 'guard_name' => 'admin']);
        foreach ($permissions as $permName) {
            $perm = Permission::query()->firstOrCreate(['name' => $permName, 'guard_name' => 'admin']);
            $role->givePermissionTo($perm);
        }

        $secret = 'JBSWY3DPEHPK3PXP';

        $admin = Admin::query()->create([
            'name' => ucfirst($roleName).' User',
            'email_normalized' => $email,
            'phone_e164' => $phone,
            'password_hash' => Hash::make('OldPassword123!'),
            'two_factor_secret' => $secret,
            'rbac_role' => $roleName,
            'is_active' => true,
            'account_settings' => [],
        ]);
        $admin->assignRole($role);

        return $admin;
    }

    private function loginAdmin2fa(Admin $admin, string $password = 'OldPassword123!'): string
    {
        $login = $this->postJson('/api/v1/auth/admin/login', [
            'email' => $admin->email_normalized,
            'password' => $password,
        ]);
        $login->assertStatus(200);
        $tempToken = (string) $login->json('data.pending_token');

        $code = TotpVerifier::codeForTimestamp($admin->two_factor_secret, time());
        $verify = $this->withToken($tempToken)->postJson('/api/v1/auth/admin/2fa/verify', [
            'code' => $code,
        ]);
        $verify->assertStatus(200);

        return (string) $verify->json('data.tokens.access_token');
    }

    public function test_super_admin_can_reset_lower_rank_admin_password_revoking_tokens_and_logging_audit(): void
    {
        $superAdmin = $this->createAdminWithRole('super@makan.test', '+201000001001', 'super_admin', ['admin.roles.manage']);
        $opsManager = $this->createAdminWithRole('ops@makan.test', '+201000001002', 'operations_manager');

        $superToken = $this->loginAdmin2fa($superAdmin);
        $opsOldToken = $this->loginAdmin2fa($opsManager);

        $response = $this->withToken($superToken)->postJson("/api/v1/admin/admins/{$opsManager->id}/reset-password", [
            'new_password' => 'NewSecurePass123!',
            'new_password_confirmation' => 'NewSecurePass123!',
        ]);

        $response->assertStatus(200)->assertJsonPath('success', true);

        // Old token of target admin is revoked
        $this->withToken($opsOldToken)->getJson('/api/v1/admin/profile')->assertStatus(401);

        // Target admin can log in with the new password
        $this->postJson('/api/v1/auth/admin/login', [
            'email' => $opsManager->email_normalized,
            'password' => 'NewSecurePass123!',
        ])->assertStatus(200);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.password_reset_by_admin',
            'actor_id' => $superAdmin->id,
            'target_id' => $opsManager->id,
        ]);
    }

    public function test_admin_cannot_reset_own_password_via_admin_reset_endpoint(): void
    {
        $superAdmin = $this->createAdminWithRole('super2@makan.test', '+201000001003', 'super_admin', ['admin.roles.manage']);
        $superToken = $this->loginAdmin2fa($superAdmin);

        $response = $this->withToken($superToken)->postJson("/api/v1/admin/admins/{$superAdmin->id}/reset-password", [
            'new_password' => 'NewSecurePass123!',
            'new_password_confirmation' => 'NewSecurePass123!',
        ]);

        $response->assertStatus(422);
    }

    public function test_lower_or_equal_rank_admin_cannot_reset_higher_or_equal_admin_password(): void
    {
        $superAdmin = $this->createAdminWithRole('super3@makan.test', '+201000001004', 'super_admin', ['admin.roles.manage']);
        $opsManager = $this->createAdminWithRole('ops2@makan.test', '+201000001005', 'operations_manager', ['admin.roles.manage']);
        $opsManager2 = $this->createAdminWithRole('ops3@makan.test', '+201000001006', 'operations_manager', ['admin.roles.manage']);

        $opsToken = $this->loginAdmin2fa($opsManager);

        // Higher rank target -> 403
        $this->withToken($opsToken)->postJson("/api/v1/admin/admins/{$superAdmin->id}/reset-password", [
            'new_password' => 'NewSecurePass123!',
            'new_password_confirmation' => 'NewSecurePass123!',
        ])->assertStatus(403);

        // Equal rank target -> 403
        $this->withToken($opsToken)->postJson("/api/v1/admin/admins/{$opsManager2->id}/reset-password", [
            'new_password' => 'NewSecurePass123!',
            'new_password_confirmation' => 'NewSecurePass123!',
        ])->assertStatus(403);
    }

    public function test_list_admins_includes_server_computed_hierarchy_flags_and_suspend_respects_hierarchy(): void
    {
        $superAdmin = $this->createAdminWithRole('super4@makan.test', '+201000001007', 'super_admin', ['admin.roles.manage', 'users.suspend']);
        $opsManager = $this->createAdminWithRole('ops4@makan.test', '+201000001008', 'operations_manager', ['users.suspend']);

        $superToken = $this->loginAdmin2fa($superAdmin);
        $opsToken = $this->loginAdmin2fa($opsManager);

        $list = $this->withToken($superToken)->getJson('/api/v1/admin/admins');
        $list->assertStatus(200);

        $items = collect($list->json('data.items'));
        $selfRow = $items->firstWhere('id', $superAdmin->id);
        $opsRow = $items->firstWhere('id', $opsManager->id);

        $this->assertTrue($selfRow['is_self']);
        $this->assertFalse($selfRow['can_manage']);
        $this->assertFalse($selfRow['can_reset_password']);

        $this->assertFalse($opsRow['is_self']);
        $this->assertTrue($opsRow['can_manage']);
        $this->assertTrue($opsRow['can_reset_password']);

        // Lower rank admin cannot suspend super_admin
        $this->withToken($opsToken)->patchJson("/api/v1/admin/users/admin/{$superAdmin->id}/suspend", [
            'reason' => 'Unauthorized attempt',
        ])->assertStatus(403);
    }
}
