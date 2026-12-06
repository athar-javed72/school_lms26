<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\Controllers\HomeController;

Route::get('widgets/{key}', [HomeController::class, 'widget'])->name('widgets.show');
