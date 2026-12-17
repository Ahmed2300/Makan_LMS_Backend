<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\Admin;
use Modules\Shared\Contracts\AuditLoggerContract;
use Modules\Shared\Http\Controllers\BaseApiController;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AdminRoleController extends BaseApiController
{
    public function __construct(
        private readonly AuditLoggerContract $audit,
    ) {}

    public function roles(): JsonResponse
    {
        $roles = Role::query()
            ->where('guard_name', 'admin')
            ->with('permissions:id,name')
            ->get();

        return $this->ok($roles);
    }

    public function permissions(): JsonResponse
    {
        return $this->ok(Permission::query()->where('guard_name', 'admin')->orderBy('name')->get());
    }

    public function storeRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);

        $role = Role::query()->firstOrCreate([
            'name' => $validated['name'],
            'guard_name' => 'admin',
        ]);
        $role->syncPermissions($validated['permissions']);

        $this->audit->log('admin.role.upserted', 'admin', $request->user()->id, 'role', (string) $role->id, ['name' => $role->name]);

        return $this->created($role->load('permissions:id,name'), 'Role saved.');
    }

    public function syncAdminRoles(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:roles,name'],
        ]);

        $targetAdmin = Admin::query()->findOrFail($id);
        $targetAdmin->syncRoles($validated['roles']);

        $this->audit->log('admin.roles.synced', 'admin', $request->user()->id, 'admin', $targetAdmin->id, ['roles' => $validated['roles']]);

        return $this->ok([
            'admin_id' => $targetAdmin->id,
            'roles' => $targetAdmin->getRoleNames(),
            'permissions' => $targetAdmin->getAllPermissions()->pluck('name'),
        ], 'Admin roles updated.');
    }
}
