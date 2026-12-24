<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ImportExport\Http\Controllers\App\ExportController;
use Modules\ImportExport\Http\Controllers\App\ImportController;
use Modules\ImportExport\Http\Controllers\App\ImportHistoryController;
use Modules\ImportExport\Http\Controllers\App\ImportMappingController;
use Modules\ImportExport\Http\Controllers\App\ImportTemplateController;
use Modules\ImportExport\Models\ExportJob;
use Modules\ImportExport\Models\ImportJob;
use Modules\ImportExport\Models\ImportMapping;

Route::get('import-jobs', [ImportHistoryController::class, 'index'])->name('import_jobs.index');
Route::get('import-jobs/create', [ImportController::class, 'create'])->name('import_jobs.create');
Route::post('import-jobs', [ImportController::class, 'store'])->name('import_jobs.store');
Route::get('import-jobs/{import_job}/map', [ImportController::class, 'map'])->name('import_jobs.map');
Route::post('import-jobs/{import_job}/validate', [ImportController::class, 'validateColumns'])->name('import_jobs.validate');
Route::get('import-jobs/{import_job}/preview', [ImportController::class, 'preview'])->name('import_jobs.preview');
Route::post('import-jobs/{import_job}/commit', [ImportController::class, 'commit'])->name('import_jobs.commit');
Route::get('import-jobs/{import_job}/error-file', [ImportController::class, 'errorFile'])->name('import_jobs.error_file');
Route::get('import-jobs/{import_job}', [ImportController::class, 'show'])->name('import_jobs.show');

Route::get('templates/{type}', ImportTemplateController::class)->name('templates.download');

Route::get('mappings', [ImportMappingController::class, 'index'])->name('mappings.index');
Route::put('mappings/{mapping}', [ImportMappingController::class, 'update'])->name('mappings.update');
Route::delete('mappings/{mapping}', [ImportMappingController::class, 'destroy'])->name('mappings.destroy');

Route::get('export-jobs', [ExportController::class, 'index'])->name('export_jobs.index');
Route::get('export-jobs/recent', [ExportController::class, 'recent'])->name('export_jobs.recent');
Route::post('export-jobs', [ExportController::class, 'store'])->middleware('throttle:exports')->name('export_jobs.store');
Route::get('export-jobs/{export_job}/download', [ExportController::class, 'download'])->name('export_jobs.download');

Route::bind('import_job', static fn (string $value): ImportJob => ImportJob::query()->where('uuid', $value)->firstOrFail());
Route::bind('mapping', static fn (string $value): ImportMapping => ImportMapping::query()->where('uuid', $value)->firstOrFail());
Route::bind('export_job', static fn (string $value): ExportJob => ExportJob::query()->where('uuid', $value)->firstOrFail());
