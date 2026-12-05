<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\Platform\AuditLogController;

Route::get('logs', [AuditLogController::class, 'index'])->name('logs.index');
