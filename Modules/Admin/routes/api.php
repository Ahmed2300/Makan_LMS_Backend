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
            Route::get('/dashboard/stats', [AdminDashboardController::class, 'stats']);
            Route::get('/audit-logs', [AdminDashboardController::class, 'auditLogs']);

            Route::get('/admins', [AdminUserManagementController::class, 'admins']);
            Route::post('/admins', [AdminUserManagementController::class, 'storeAdmin']);

            Route::get('/users', [AdminUserManagementController::class, 'index']);
            Route::patch('/users/{guard}/{id}/suspend', [AdminUserManagementController::class, 'suspend'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin']);
            Route::patch('/users/{guard}/{id}/activate', [AdminUserManagementController::class, 'activate'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin']);
            Route::post('/users/{guard}/{id}/reset-password', [AdminUserManagementController::class, 'resetPassword'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent']);
            Route::delete('/users/{guard}/{id}', [AdminUserManagementController::class, 'softDelete'])
                ->whereIn('guard', ['agent', 'teacher', 'student', 'parent', 'admin']);

            Route::get('/approvals', [AdminApprovalController::class, 'index']);
            Route::patch('/agents/{id}/approve', [AdminApprovalController::class, 'approveAgent']);
            Route::patch('/agents/{id}/reject', [AdminApprovalController::class, 'rejectAgent']);
            Route::patch('/teachers/{id}/approve', [AdminApprovalController::class, 'approveTeacher']);
            Route::patch('/teachers/{id}/reject', [AdminApprovalController::class, 'rejectTeacher']);
            Route::patch('/teachers/{id}/visibility', [AdminApprovalController::class, 'setTeacherVisibility']);

            Route::get('/teachers/{id}/documents/{docId}/file', [AdminTeacherDocumentController::class, 'file']);
            Route::patch('/teachers/{id}/documents/{docId}', [AdminTeacherDocumentController::class, 'review']);

            Route::get('/subjects', [AdminCatalogController::class, 'subjects']);
            Route::post('/subjects', [AdminCatalogController::class, 'storeSubject']);
            Route::put('/subjects/{id}', [AdminCatalogController::class, 'updateSubject']);
            Route::delete('/subjects/{id}', [AdminCatalogController::class, 'destroySubject']);

            Route::get('/curricula', [AdminCatalogController::class, 'curricula']);
            Route::post('/curricula', [AdminCatalogController::class, 'storeCurriculum']);
            Route::put('/curricula/{id}', [AdminCatalogController::class, 'updateCurriculum']);
            Route::delete('/curricula/{id}', [AdminCatalogController::class, 'destroyCurriculum']);

            Route::get('/parent-links', [AdminCatalogController::class, 'parentLinks']);
            Route::patch('/parent-links/{id}/revoke', [AdminCatalogController::class, 'revokeParentLink']);
            Route::get('/code-sequences', [AdminCatalogController::class, 'codeSequences']);

            Route::get('/settings', [AdminSettingController::class, 'index']);
            Route::put('/settings', [AdminSettingController::class, 'update']);

            Route::get('/roles', [AdminRoleController::class, 'roles']);
            Route::get('/permissions', [AdminRoleController::class, 'permissions']);
            Route::post('/roles', [AdminRoleController::class, 'storeRole']);
            Route::patch('/admins/{id}/roles', [AdminRoleController::class, 'syncAdminRoles']);

            Route::post('/uploads/image', [AdminUploadController::class, 'uploadImage']);

            Route::get('/profile', [AdminProfileController::class, 'show']);
            Route::put('/profile', [AdminProfileController::class, 'update']);
            Route::put('/profile/password', [AdminProfileController::class, 'updatePassword']);
            Route::post('/profile/avatar', [AdminProfileController::class, 'uploadAvatar']);
            Route::post('/profile/cover', [AdminProfileController::class, 'uploadCover']);
        });
});
