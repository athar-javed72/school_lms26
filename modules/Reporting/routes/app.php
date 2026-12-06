<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\Controllers\HomeController;

Route::get('widgets/{key}', [HomeController::class, 'widget'])->name('widgets.show');
Route::post('view-as', [HomeController::class, 'viewAs'])->name('view_as');
