<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\App\BulkOperationController;
use Modules\Core\Http\Controllers\App\NumberingController;
use Modules\Core\Http\Controllers\App\PeriodLockController;

Route::get('period-locks', [PeriodLockController::class, 'index'])->name('period_locks.index');
Route::post('period-locks', [PeriodLockController::class, 'store'])->name('period_locks.store');
Route::post('period-locks/unlock-request', [PeriodLockController::class, 'unlockRequest'])->name('period_locks.unlock_request');
Route::get('bulk-operations', [BulkOperationController::class, 'index'])->name('bulk_operations.index');
Route::get('bulk-operations/{bulkOperation}', [BulkOperationController::class, 'show'])->name('bulk_operations.show');
Route::get('bulk-operations/{bulkOperation}/progress', [BulkOperationController::class, 'progress'])->name('bulk_operations.progress');
Route::get('numbering', [NumberingController::class, 'edit'])->name('numbering.edit');
Route::put('numbering', [NumberingController::class, 'update'])->name('numbering.update');
