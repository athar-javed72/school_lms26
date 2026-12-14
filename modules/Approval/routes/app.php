<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Approval\Http\Controllers\App\BulkApproveController;
use Modules\Approval\Http\Controllers\App\DelegationController;
use Modules\Approval\Http\Controllers\App\InboxController;
use Modules\Approval\Http\Controllers\App\PeriodUnlockController;
use Modules\Approval\Http\Controllers\App\RequestController;
use Modules\Approval\Http\Controllers\App\WorkflowController;

Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
Route::post('period-unlock-requests', [PeriodUnlockController::class, 'store'])->name('period_unlock_requests.store');

Route::get('my-requests', [RequestController::class, 'my'])->name('my_requests.index');
Route::get('requests', [RequestController::class, 'index'])->name('requests.index');
Route::get('requests/{request}', [RequestController::class, 'show'])->name('requests.show');
Route::post('requests/{request}/decide', [RequestController::class, 'decide'])->name('requests.decide');
Route::post('requests/{request}/withdraw', [RequestController::class, 'withdraw'])->name('requests.withdraw');
Route::post('requests/{request}/resubmit', [RequestController::class, 'resubmit'])->name('requests.resubmit');
Route::post('requests/bulk-approve', [BulkApproveController::class, 'store'])->name('requests.bulk_approve');

Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows.index');
Route::post('workflows', [WorkflowController::class, 'store'])->name('workflows.store');
Route::get('workflows/{workflow}/edit', [WorkflowController::class, 'edit'])->name('workflows.edit');
Route::put('workflows/{workflow}', [WorkflowController::class, 'update'])->name('workflows.update');

Route::get('delegations', [DelegationController::class, 'index'])->name('delegations.index');
Route::post('delegations', [DelegationController::class, 'store'])->name('delegations.store');
Route::delete('delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');
