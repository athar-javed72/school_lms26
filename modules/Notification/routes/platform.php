<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\Http\Controllers\Platform\NotificationCenterController;
use Modules\Notification\Http\Controllers\Platform\PlatformSmsProviderController;
use Modules\Notification\Http\Controllers\Platform\PreferenceController;

Route::get('notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
Route::post('notifications/read-all', [NotificationCenterController::class, 'markAllRead'])->name('notifications.mark_all_read');
Route::post('notifications/{notification}/read', [NotificationCenterController::class, 'markRead'])->name('notifications.mark_read');

Route::get('preferences', [PreferenceController::class, 'edit'])->name('preferences.edit');
Route::put('preferences', [PreferenceController::class, 'update'])->name('preferences.update');

Route::put('platform-sms-provider', [PlatformSmsProviderController::class, 'update'])->name('platform_sms_provider.update');
