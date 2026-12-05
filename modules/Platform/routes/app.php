<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\App\AnnouncementDismissController;
use Modules\Platform\Http\Controllers\App\ImpersonationController;
use Modules\Platform\Http\Controllers\App\SupportGrantController;

Route::get('support-access-grants', [SupportGrantController::class, 'index'])->name('support_access_grants.index');
Route::post('support-access-grants/{grant}/approve', [SupportGrantController::class, 'approve'])->name('support_access_grants.approve');
Route::post('support-access-grants/{grant}/reject', [SupportGrantController::class, 'reject'])->name('support_access_grants.reject');
Route::post('support-access-grants/{grant}/revoke', [SupportGrantController::class, 'revoke'])->name('support_access_grants.revoke');
Route::post('announcements/{announcement}/dismiss', [AnnouncementDismissController::class, 'dismiss'])->name('announcements.dismiss');
Route::post('impersonation/end', [ImpersonationController::class, 'end'])->name('impersonation.end');
