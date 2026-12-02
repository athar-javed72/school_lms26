<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\App\ContextSwitchController;
use Modules\Identity\Http\Controllers\App\EffectivePermissionController;
use Modules\Identity\Http\Controllers\App\PasswordController;
use Modules\Identity\Http\Controllers\App\PermissionOverrideController;
use Modules\Identity\Http\Controllers\App\ProfileController;
use Modules\Identity\Http\Controllers\App\RoleAssignmentController;
use Modules\Identity\Http\Controllers\App\RoleController;
use Modules\Identity\Http\Controllers\App\RoleResetController;
use Modules\Identity\Http\Controllers\App\SessionAdminController;
use Modules\Identity\Http\Controllers\App\SessionController;
use Modules\Identity\Http\Controllers\App\TrustedDeviceController;
use Modules\Identity\Http\Controllers\App\TwoFactorSetupController;
use Modules\Identity\Http\Controllers\App\UserController;
use Modules\Identity\Http\Controllers\App\UserDeactivateController;
use Modules\Identity\Http\Controllers\App\UserManageController;
use Modules\Identity\Models\TrustedDevice;
use Modules\Identity\Models\UserPermissionOverride;
use Modules\Identity\Models\UserRoleAssignment;

Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

Route::get('password', [PasswordController::class, 'edit'])->name('password.edit');
Route::put('password', [PasswordController::class, 'update'])->name('password.update');

Route::get('two-factor', [TwoFactorSetupController::class, 'edit'])->name('two_factor.edit');
Route::post('two-factor/enable', [TwoFactorSetupController::class, 'enable'])->name('two_factor.enable');
Route::post('two-factor/confirm', [TwoFactorSetupController::class, 'confirm'])->name('two_factor.confirm');
Route::post('two-factor/recovery', [TwoFactorSetupController::class, 'downloadRecovery'])->name('two_factor.recovery');

Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
Route::delete('sessions/trusted-devices/{trusted_device}', [SessionController::class, 'destroyTrustedDevice'])
    ->name('trusted_devices.destroy');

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
Route::delete('trusted-devices/{trusted_device}', [TrustedDeviceController::class, 'destroy'])->name('trusted_devices.admin.destroy');

Route::post('context/switch', ContextSwitchController::class)->name('context.switch');

Route::bind('role_assignment', static function (string $value): UserRoleAssignment {
    return UserRoleAssignment::query()->where('uuid', $value)->firstOrFail();
});

Route::bind('permission_override', static function (string $value): UserPermissionOverride {
    return UserPermissionOverride::query()->where('uuid', $value)->firstOrFail();
});

Route::bind('trusted_device', static function (string $value): TrustedDevice {
    return TrustedDevice::query()->where('uuid', $value)->firstOrFail();
});
