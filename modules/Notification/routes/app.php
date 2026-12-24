<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notification\Http\Controllers\App\BroadcastController;
use Modules\Notification\Http\Controllers\App\DeliveryLogController;
use Modules\Notification\Http\Controllers\App\NotificationCenterController;
use Modules\Notification\Http\Controllers\App\PreferenceController;
use Modules\Notification\Http\Controllers\App\ProviderController;
use Modules\Notification\Http\Controllers\App\RuleController;
use Modules\Notification\Http\Controllers\App\TemplateController;

Route::get('notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
Route::post('notifications/read-all', [NotificationCenterController::class, 'markAllRead'])->name('notifications.mark_all_read');
Route::post('notifications/{notification}/read', [NotificationCenterController::class, 'markRead'])->name('notifications.mark_read');

Route::get('preferences', [PreferenceController::class, 'edit'])->name('preferences.edit');
Route::put('preferences', [PreferenceController::class, 'update'])->name('preferences.update');

Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
Route::get('templates/{event}/{channel}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
Route::put('templates/{event}/{channel}', [TemplateController::class, 'update'])->name('templates.update');
Route::delete('templates/{event}/{channel}', [TemplateController::class, 'reset'])->name('templates.reset');

Route::get('rules', [RuleController::class, 'index'])->name('rules.index');
Route::put('rules/{event}', [RuleController::class, 'update'])->name('rules.update');

Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
Route::get('providers/create', [ProviderController::class, 'create'])->name('providers.create');
Route::post('providers', [ProviderController::class, 'store'])->name('providers.store');
Route::get('providers/{provider}/edit', [ProviderController::class, 'edit'])->name('providers.edit');
Route::put('providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
Route::delete('providers/{provider}', [ProviderController::class, 'destroy'])->name('providers.destroy');
Route::post('providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test');

Route::get('delivery-logs', [DeliveryLogController::class, 'index'])->name('delivery_logs.index');
Route::get('delivery-logs/{dispatch}', [DeliveryLogController::class, 'show'])->name('delivery_logs.show');
Route::post('delivery-logs/{dispatch}/resend', [DeliveryLogController::class, 'resend'])->name('delivery_logs.resend');

Route::get('broadcasts/create', [BroadcastController::class, 'create'])->name('broadcasts.create');
Route::post('broadcasts/estimate', [BroadcastController::class, 'estimate'])->name('broadcasts.estimate');
Route::post('broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');
