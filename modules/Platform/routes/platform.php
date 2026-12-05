<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\Platform\AnnouncementController;
use Modules\Platform\Http\Controllers\Platform\HealthController;
use Modules\Platform\Http\Controllers\Platform\ModuleEntitlementController;
use Modules\Platform\Http\Controllers\Platform\OrganizationController;
use Modules\Platform\Http\Controllers\Platform\PlanController;
use Modules\Platform\Http\Controllers\Platform\SupportAccessController;
use Modules\Platform\Http\Controllers\Platform\UsageController;

Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
Route::get('organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
Route::post('organizations/draft', [OrganizationController::class, 'draft'])->name('organizations.draft');
Route::post('organizations', [OrganizationController::class, 'store'])->name('organizations.store');
Route::get('organizations/slug', [OrganizationController::class, 'slug'])->name('organizations.slug');
Route::get('organizations/{organization}', [OrganizationController::class, 'show'])->name('organizations.show');
Route::get('organizations/{organization}/state', [OrganizationController::class, 'state'])->name('organizations.state');
Route::post('organizations/{organization}/state', [OrganizationController::class, 'updateState'])->name('organizations.state.update');
Route::get('organizations/{organization}/domains', [OrganizationController::class, 'domains'])->name('organization_domains.index');
Route::post('organizations/{organization}/domains', [OrganizationController::class, 'updateSlug'])->name('organization_domains.update');

Route::get('module-entitlements/{organization?}', [ModuleEntitlementController::class, 'edit'])->name('module_entitlements.edit');
Route::post('module-entitlements/{organization}', [ModuleEntitlementController::class, 'update'])->name('module_entitlements.update');

Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
Route::get('plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');

Route::get('usage', [UsageController::class, 'index'])->name('usage.index');

Route::get('support-access', [SupportAccessController::class, 'index'])->name('support_access.index');
Route::get('support-access/create', [SupportAccessController::class, 'create'])->name('support_access.create');
Route::post('support-access', [SupportAccessController::class, 'store'])->name('support_access.store');
Route::get('support-access/impersonate', [SupportAccessController::class, 'impersonate'])->name('support_access.impersonate');
Route::post('support-access/{grant}/impersonate', [SupportAccessController::class, 'start'])->name('support_access.impersonate.start');

Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');

Route::get('health', [HealthController::class, 'show'])->name('health.show');
Route::post('health/jobs/{uuid}/retry', [HealthController::class, 'retry'])->name('health.retry');
Route::post('health/jobs/{uuid}/discard', [HealthController::class, 'discard'])->name('health.discard');
