<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\AdminApprovalController;
use Modules\Admin\Http\Controllers\AdminCatalogController;
use Modules\Admin\Http\Controllers\AdminDashboardController;
use Modules\Admin\Http\Controllers\AdminProfileController;
use Modules\Admin\Http\Controllers\AdminRoleController;
use Modules\Admin\Http\Controllers\AdminSettingController;
use Modules\Admin\Http\Controllers\AdminTeacherDocumentController;
use Modules\Admin\Http\Controllers\AdminUploadController;
use Modules\Admin\Http\Controllers\AdminUserManagementController;
use Modules\Admin\Http\Controllers\PublicSettingsController;

Route::prefix('v1')->group(function (): void {
    Route::get('/public/settings', [PublicSettingsController::class, 'index']);

    Route::prefix('admin')
        ->middleware(['auth.multi:admin', 'admin.2fa', 'admin.rbac'])
        ->group(function (): void {
            Route::get('/dashboard/stats', [AdminDashboardController::class, 'stats'])
                ->middleware('admin.rbac:admin.dashboard.view');
            Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs'])
                ->middleware('admin.rbac:admin.audit_logs.view');

            Route::get('/admins', [AdminUserManagementController::class, 'admins'])
                ->middleware('admin.rbac:admin.roles.manage');
            Route::post('/admins', [AdminUserManagementController::class, 'storeAdmin'])
                ->middleware('admin.rbac:admin.roles.manage');
            Route::post('/admins/{id}/reset-password', [AdminUserManagementController::class, 'resetAdminPassword'])
                ->middleware('admin.rbac:admin.roles.manage');

            Route::get('/users', [AdminUserManagementController::class, 'index'])
                ->middleware('admin.rbac:admin.users.view');
            Route::post('/users', [AdminUserManagementController::class, 'storeUser'])
                ->middleware('admin.rbac:admin.users.activate');
            Route::get('/users/{guard}/{id}', [AdminUserManagementController::class, 'showUser'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent'])
                ->middleware('admin.rbac:admin.users.view');
            Route::put('/users/{guard}/{id}', [AdminUserManagementController::class, 'updateUser'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent'])
                ->middleware('admin.rbac:admin.users.activate');
            Route::patch('/users/{guard}/{id}/suspend', [AdminUserManagementController::class, 'suspend'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin'])
                ->middleware('admin.rbac:admin.users.suspend');
            Route::patch('/users/{guard}/{id}/activate', [AdminUserManagementController::class, 'activate'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin'])
                ->middleware('admin.rbac:admin.users.activate');
            Route::post('/users/{guard}/{id}/reset-password', [AdminUserManagementController::class, 'resetPassword'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent'])
                ->middleware('admin.rbac:admin.users.reset_password');
            Route::delete('/users/{guard}/{id}', [AdminUserManagementController::class, 'softDelete'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin'])
                ->middleware('admin.rbac:admin.users.delete');

            Route::get('/approvals', [AdminApprovalController::class, 'index'])
                ->middleware('admin.rbac:admin.approvals.view');
            Route::patch('/agents/{id}/approve', [AdminApprovalController::class, 'approveAgent'])
                ->middleware('admin.rbac:admin.approvals.manage');
            Route::patch('/agents/{id}/reject', [AdminApprovalController::class, 'rejectAgent'])
                ->middleware('admin.rbac:admin.approvals.manage');
            Route::patch('/teachers/{id}/approve', [AdminApprovalController::class, 'approveTeacher'])
                ->middleware('admin.rbac:admin.approvals.manage');
            Route::patch('/teachers/{id}/reject', [AdminApprovalController::class, 'rejectTeacher'])
                ->middleware('admin.rbac:admin.approvals.manage');
            Route::patch('/teachers/{id}/visibility', [AdminApprovalController::class, 'setTeacherVisibility'])
                ->middleware('admin.rbac:admin.teachers.visibility');

            Route::get('/teachers/{id}/documents/{docId}/file', [AdminTeacherDocumentController::class, 'file'])
                ->middleware('admin.rbac:admin.approvals.view');
            Route::patch('/teachers/{id}/documents/{docId}', [AdminTeacherDocumentController::class, 'review'])
                ->middleware('admin.rbac:admin.approvals.manage');

            Route::get('/subjects', [AdminCatalogController::class, 'subjects'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::post('/subjects', [AdminCatalogController::class, 'storeSubject'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::put('/subjects/{id}', [AdminCatalogController::class, 'updateSubject'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::delete('/subjects/{id}', [AdminCatalogController::class, 'destroySubject'])
                ->middleware('admin.rbac:admin.catalog.manage');

            Route::get('/curricula', [AdminCatalogController::class, 'curricula'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::post('/curricula', [AdminCatalogController::class, 'storeCurriculum'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::put('/curricula/{id}', [AdminCatalogController::class, 'updateCurriculum'])
                ->middleware('admin.rbac:admin.catalog.manage');
            Route::delete('/curricula/{id}', [AdminCatalogController::class, 'destroyCurriculum'])
                ->middleware('admin.rbac:admin.catalog.manage');

            Route::get('/parent-links', [AdminCatalogController::class, 'parentLinks'])
                ->middleware('admin.rbac:admin.parent_links.manage');
            Route::patch('/parent-links/{id}/revoke', [AdminCatalogController::class, 'revokeParentLink'])
                ->middleware('admin.rbac:admin.parent_links.manage');
            Route::get('/code-sequences', [AdminCatalogController::class, 'codeSequences'])
                ->middleware('admin.rbac:admin.sequences.view');

            Route::get('/settings', [AdminSettingController::class, 'index'])
                ->middleware('admin.rbac:admin.settings.view');
            Route::put('/settings', [AdminSettingController::class, 'update'])
                ->middleware('admin.rbac:admin.settings.update');

            Route::get('/roles', [AdminRoleController::class, 'roles'])
                ->middleware('admin.rbac:admin.roles.manage');
            Route::get('/permissions', [AdminRoleController::class, 'permissions'])
                ->middleware('admin.rbac:admin.roles.manage');
            Route::post('/roles', [AdminRoleController::class, 'storeRole'])
                ->middleware('admin.rbac:admin.roles.manage');
            Route::patch('/admins/{id}/roles', [AdminRoleController::class, 'syncAdminRoles'])
                ->middleware('admin.rbac:admin.roles.manage');

            Route::post('/uploads/image', [AdminUploadController::class, 'uploadImage']);

            Route::get('/profile', [AdminProfileController::class, 'show']);
            Route::put('/profile', [AdminProfileController::class, 'update']);
            Route::put('/profile/password', [AdminProfileController::class, 'updatePassword']);
            Route::post('/profile/avatar', [AdminProfileController::class, 'uploadAvatar']);
            Route::post('/profile/cover', [AdminProfileController::class, 'uploadCover']);
        });
});
