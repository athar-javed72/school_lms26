<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Document\Http\Controllers\App\DocumentTemplateController;
use Modules\Document\Http\Controllers\App\IssuedDocumentController;
use Modules\Document\Models\DocumentTemplate;
use Modules\Document\Models\IssuedDocument;

Route::get('templates', [DocumentTemplateController::class, 'index'])->name('templates.index');
Route::post('templates', [DocumentTemplateController::class, 'store'])->name('templates.store');
Route::get('templates/preview-type/{type}', [DocumentTemplateController::class, 'previewType'])->name('templates.preview_type');
Route::get('templates/{template}/edit', [DocumentTemplateController::class, 'edit'])->name('templates.edit');
Route::put('templates/{template}', [DocumentTemplateController::class, 'update'])->name('templates.update');
Route::delete('templates/{template}', [DocumentTemplateController::class, 'destroy'])->name('templates.destroy');
Route::get('templates/{template}/preview', [DocumentTemplateController::class, 'preview'])->name('templates.preview');
Route::get('templates/{template}/signature/{file_uuid}', [DocumentTemplateController::class, 'signature'])->name('templates.signature');

Route::get('issued', [IssuedDocumentController::class, 'index'])->name('issued.index');
Route::get('issued/{issued_document}', [IssuedDocumentController::class, 'show'])->name('issued.show');
Route::get('issued/{issued_document}/download', [IssuedDocumentController::class, 'download'])->name('issued.download');
Route::post('issued/{issued_document}/reprint', [IssuedDocumentController::class, 'reprint'])->name('issued.reprint');
Route::get('issued/{issued_document}/manage', [IssuedDocumentController::class, 'manage'])->name('issued.manage');
Route::post('issued/{issued_document}/reissue', [IssuedDocumentController::class, 'reissue'])->name('issued.reissue');
Route::post('issued/{issued_document}/revoke', [IssuedDocumentController::class, 'revoke'])->name('issued.revoke');

Route::bind('template', static fn (string $value): DocumentTemplate => DocumentTemplate::query()->where('uuid', $value)->firstOrFail());
Route::bind('issued_document', static fn (string $value): IssuedDocument => IssuedDocument::query()->where('uuid', $value)->firstOrFail());
