<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Platform\PasswordController;
use Modules\Identity\Http\Controllers\Platform\PlatformUserController;
use Modules\Identity\Http\Controllers\Platform\ProfileController;
use Modules\Identity\Http\Controllers\Platform\SessionController;
use Modules\Identity\Http\Controllers\Platform\TwoFactorSetupController;
use Modules\Identity\Models\TrustedDevice;

Route::get('platform-users', [PlatformUserController::class, 'index'])->name('platform_users.index');
Route::post('platform-users', [PlatformUserController::class, 'store'])->name('platform_users.store');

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

Route::bind('trusted_device', static function (string $value): TrustedDevice {
    return TrustedDevice::query()->withoutGlobalScopes()->where('uuid', $value)->firstOrFail();
});
