<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Auth\ImpersonationConsumeController;
use Modules\Identity\Http\Controllers\Auth\LoginController;
use Modules\Identity\Http\Controllers\Auth\OtpController;
use Modules\Identity\Http\Controllers\Auth\PasswordResetController;
use Modules\Identity\Http\Controllers\Auth\TwoFactorChallengeController;

$platformHost = config('darsora.hosts.platform');

// Platform host routes must register first so they win over domain-less tenant guest routes.
if (is_string($platformHost) && $platformHost !== '') {
    Route::domain($platformHost)->middleware(['platform.guest'])->group(function (): void {
        Route::get('login', [LoginController::class, 'platformShow'])->name('platform.login');
        Route::post('login', [LoginController::class, 'platformStore'])->name('platform.login.store');
        Route::post('logout', [LoginController::class, 'destroy'])->name('platform.logout');

        Route::middleware('auth')->group(function (): void {
            Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('platform.two_factor.challenge');
            Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'verify'])->name('platform.two_factor.challenge.verify');
        });
    });
}

Route::middleware(['tenant.guest'])->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('otp', [OtpController::class, 'showRequest'])->name('otp.request.show');
    Route::post('otp', [OtpController::class, 'submitRequest'])->name('otp.request');
    Route::get('otp/verify', [OtpController::class, 'showVerify'])->name('otp.verify.show');
    Route::post('otp/verify', [OtpController::class, 'submitVerify'])->name('otp.verify');

    Route::get('password/forgot', [PasswordResetController::class, 'showRequest'])->name('password.request.show');
    Route::post('password/forgot', [PasswordResetController::class, 'submitRequest'])->name('password.request');

    Route::get('password/reset/{token?}', [PasswordResetController::class, 'showReset'])->name('password.reset.show');
    Route::post('password/reset', [PasswordResetController::class, 'submitReset'])->name('password.reset');

    Route::middleware('auth')->group(function (): void {
        Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two_factor.challenge');
        Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'verify'])->name('two_factor.challenge.verify');
    });

    Route::get('impersonate/{token}', ImpersonationConsumeController::class)
        ->middleware('signed')
        ->name('impersonate.consume');
});
