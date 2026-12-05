<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\App\BrandingController;
use Modules\Settings\Http\Controllers\App\LanguageController;
use Modules\Settings\Http\Controllers\App\SettingController;
use Modules\Settings\Http\Controllers\App\TerminologyController;

Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
Route::get('settings/{category}', [SettingController::class, 'edit'])->name('settings.edit');
Route::put('settings/{category}', [SettingController::class, 'update'])->name('settings.update');
Route::get('branding', [BrandingController::class, 'edit'])->name('branding.edit');
Route::put('branding', [BrandingController::class, 'update'])->name('branding.update');
Route::get('language', [LanguageController::class, 'edit'])->name('language.edit');
Route::put('language', [LanguageController::class, 'update'])->name('language.update');
Route::get('terminology', [TerminologyController::class, 'index'])->name('terminology.index');
Route::put('terminology', [TerminologyController::class, 'update'])->name('terminology.update');
