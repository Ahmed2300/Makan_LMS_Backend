<?php

declare(strict_types=1);

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Admin\DTOs\AccountActionDto;
use Modules\Admin\Http\Requests\ResetAdminPasswordRequest;
use Modules\Admin\Http\Requests\SoftDeleteUserRequest;
use Modules\Admin\Http\Requests\StoreAdminRequest;
use Modules\Admin\Http\Requests\StorePlatformUserRequest;
use Modules\Admin\Http\Requests\SuspendAccountRequest;
use Modules\Admin\Http\Requests\UpdatePlatformUserRequest;
use Modules\Admin\Http\Resources\AdminResource;
use Modules\Admin\Services\AdminUserManagementService;
use Modules\Shared\Enums\GuardType;
use Modules\Shared\Http\Controllers\BaseApiController;

class AdminUserManagementController extends BaseApiController
{
    public function __construct(
        private readonly AdminUserManagementService $users,
    ) {}

    public function admins(Request $request): JsonResponse
    {
        return $this->ok($this->users->listAdmins($request->user()));
    }

    public function resetAdminPassword(ResetAdminPasswordRequest $request, string $id): JsonResponse
    {
        $this->users->resetAdminPassword(
            $request->user(),
            $id,
            $request->validated('new_password'),
            $request->ip()
        );

        return $this->ok(null, 'Admin password reset and all sessions revoked.');
    }

    public function storeAdmin(StoreAdminRequest $request): JsonResponse
    {
        $admin = $this->users->createAdmin(
            $request->user(),
            $request->validated(),
            $request->ip()
        );

        return $this->created(
            (new AdminResource($admin->load('roles')))->resolve($request),
            'تم إضافة مدير النظام بنجاح.'
        );
    }

    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->users->list($request->query('guard'), $request->query('status')));
    }

    public function storeUser(StorePlatformUserRequest $request): JsonResponse
    {
        $created = $this->users->createPlatformUser(
            $request->user(),
            $request->validated(),
            $request->ip()
        );

        return $this->created($created, 'تم إضافة المستخدم بنجاح.');
    }

    public function showUser(string $guard, string $id): JsonResponse
    {
        return $this->ok($this->users->getPlatformUser(GuardType::from($guard), $id));
    }

    public function updateUser(UpdatePlatformUserRequest $request, string $guard, string $id): JsonResponse
    {
        $updated = $this->users->updatePlatformUser(
            $request->user(),
            GuardType::from($guard),
            $id,
            $request->validated(),
            $request->ip(),
        );

        return $this->ok($updated, 'تم تحديث بيانات المستخدم بنجاح.');
    }

    public function suspend(SuspendAccountRequest $request, string $guard, string $id): JsonResponse
    {
        $this->users->suspend(
            $request->user(),
            GuardType::from($guard),
            $id,
            AccountActionDto::fromArray($request->validated())
        );

        return $this->ok(null, 'Account suspended and tokens revoked.');
    }

    public function activate(Request $request, string $guard, string $id): JsonResponse
    {
        $this->users->activate($request->user(), GuardType::from($guard), $id);

        return $this->ok(null, 'Account activated.');
    }

    public function softDelete(SoftDeleteUserRequest $request, string $guard, string $id): JsonResponse
    {
        $this->users->softDelete(
            $request->user(),
            GuardType::from($guard),
            $id,
            AccountActionDto::fromArray($request->validated())
        );

        return $this->ok(null, 'Account soft-deleted and tokens revoked.');
    }

    public function resetPassword(Request $request, string $guard, string $id): JsonResponse
    {
        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        $this->users->resetPassword(
            $request->user(),
            GuardType::from($guard),
            $id,
            $validated['new_password']
        );

        return $this->ok(null, 'Password reset and all sessions revoked.');
    }
}
