<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\Controllers\HomeController;

$resolvedPortal = 'app';
if (isset($portalName) && is_string($portalName) && $portalName !== '') {
    $resolvedPortal = $portalName;
}

Route::get('/', [HomeController::class, 'show'])->name($resolvedPortal.'.home');
