<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Controllers\FakeCashierSessionController;

Route::portalResource('cashier-sessions', FakeCashierSessionController::class)
    ->only(['index', 'store', 'show', 'update']);
