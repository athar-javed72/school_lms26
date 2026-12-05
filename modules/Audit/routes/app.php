<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\App\AuditLogController;
use Modules\Audit\Http\Controllers\App\LoginHistoryController;
use Modules\Audit\Http\Controllers\App\RecordHistoryController;

Route::get('logs', [AuditLogController::class, 'index'])->name('logs.index');
Route::get('logs/{log}', [AuditLogController::class, 'show'])->name('logs.show');
Route::get('record-history/{type}/{record}', [RecordHistoryController::class, 'show'])->name('record_history.show');
Route::get('login-history', [LoginHistoryController::class, 'index'])->name('login_history.index');
