<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\App\ContextSwitchController;
use Modules\Identity\Http\Controllers\App\EffectivePermissionController;
use Modules\Identity\Http\Controllers\App\PermissionOverrideController;
use Modules\Identity\Http\Controllers\App\RoleAssignmentController;
use Modules\Identity\Http\Controllers\App\RoleController;
use Modules\Identity\Http\Controllers\App\RoleResetController;
use Modules\Identity\Http\Controllers\App\SessionAdminController;
use Modules\Identity\Http\Controllers\App\TrustedDeviceController;
use Modules\Identity\Http\Controllers\App\UserController;
use Modules\Identity\Http\Controllers\App\UserDeactivateController;
use Modules\Identity\Http\Controllers\App\UserManageController;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;

Route::portalResource('users', UserController::class)->except(['destroy']);

Route::post('users/{user}/manage', UserManageController::class)->name('users.manage');
Route::post('users/{user}/deactivate', UserDeactivateController::class)->name('users.deactivate');

Route::portalResource('roles', RoleController::class)->except(['show']);
Route::post('roles/{role}/reset', RoleResetController::class)->name('roles.reset');

Route::get('role-assignments/create', [RoleAssignmentController::class, 'create'])->name('role_assignments.create');
Route::post('role-assignments', [RoleAssignmentController::class, 'store'])->name('role_assignments.store');
Route::delete('role-assignments/{role_assignment}', [RoleAssignmentController::class, 'destroy'])
    ->name('role_assignments.destroy');

Route::get('permission-overrides', [PermissionOverrideController::class, 'index'])->name('permission_overrides.index');
Route::post('permission-overrides', [PermissionOverrideController::class, 'store'])->name('permission_overrides.store');
Route::delete('permission-overrides/{permission_override}', [PermissionOverrideController::class, 'destroy'])
    ->name('permission_overrides.destroy');

Route::get('effective-permissions/{user}', [EffectivePermissionController::class, 'show'])
    ->name('effective_permissions.show');

Route::get('sessions-admin', [SessionAdminController::class, 'index'])->name('sessions_admin.index');
Route::delete('sessions-admin/{session}', [SessionAdminController::class, 'destroy'])->name('sessions_admin.destroy');

Route::get('trusted-devices', [TrustedDeviceController::class, 'index'])->name('trusted_devices.index');

Route::post('context/switch', ContextSwitchController::class)->name('context.switch');

Route::bind('role_assignment', static function (string $value): UserRoleAssignment {
    return UserRoleAssignment::query()->where('uuid', $value)->firstOrFail();
});

Route::bind('permission_override', static function (string $value): UserPermissionOverride {
    return UserPermissionOverride::query()->where('uuid', $value)->firstOrFail();
});
