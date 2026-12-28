<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Academic\Http\Controllers\App\AcademicSessionController;
use Modules\Academic\Http\Controllers\App\EducationLevelController;
use Modules\Academic\Http\Controllers\App\StudyGroupController;
use Modules\Academic\Http\Controllers\App\SubjectController;

// SCR-ACD-001, SCR-ACD-002, SCR-ACD-004: Sessions
Route::get('/sessions', [AcademicSessionController::class, 'index'])
    ->name('sessions.index');
Route::get('/sessions/create', [AcademicSessionController::class, 'create'])
    ->name('sessions.create');
Route::post('/sessions', [AcademicSessionController::class, 'store'])
    ->name('sessions.store');
Route::get('/sessions/{session}/edit', [AcademicSessionController::class, 'edit'])
    ->name('sessions.edit');
Route::put('/sessions/{session}', [AcademicSessionController::class, 'update'])
    ->name('sessions.update');
Route::delete('/sessions/{session}', [AcademicSessionController::class, 'destroy'])
    ->name('sessions.destroy');
Route::get('/sessions/{session}/activate', [AcademicSessionController::class, 'showActivate'])
    ->name('sessions.activate');
Route::post('/sessions/{session}/activate', [AcademicSessionController::class, 'activate'])
    ->name('sessions.activate.store');
Route::post('/sessions/{session}/start-closing', [AcademicSessionController::class, 'startClosing'])
    ->name('sessions.start_closing');
Route::post('/sessions/{session}/close', [AcademicSessionController::class, 'close'])
    ->name('sessions.close');

// SCR-ACD-006: Education levels and progressions
Route::get('/education-levels', [EducationLevelController::class, 'index'])
    ->name('education_levels.index');
Route::post('/education-levels', [EducationLevelController::class, 'store'])
    ->name('education_levels.store');
Route::put('/education-levels/{level}', [EducationLevelController::class, 'update'])
    ->name('education_levels.update');
Route::post('/education-levels/{level}/move', [EducationLevelController::class, 'move'])
    ->name('education_levels.move');
Route::post('/education-levels/{level}/deactivate', [EducationLevelController::class, 'deactivate'])
    ->name('education_levels.deactivate');
Route::post('/education-levels/progressions', [EducationLevelController::class, 'storeProgression'])
    ->name('education_levels.progressions.store');
Route::delete('/education-levels/progressions', [EducationLevelController::class, 'destroyProgression'])
    ->name('education_levels.progressions.destroy');

// SCR-ACD-007: Study groups, levels, elective buckets, and subject mappings
Route::get('/study-groups', [StudyGroupController::class, 'index'])
    ->name('study_groups.index');
Route::post('/study-groups', [StudyGroupController::class, 'store'])
    ->name('study_groups.store');
Route::put('/study-groups/{group}', [StudyGroupController::class, 'update'])
    ->name('study_groups.update');
Route::delete('/study-groups/{group}', [StudyGroupController::class, 'destroy'])
    ->name('study_groups.destroy');
Route::post('/study-groups/{group}/levels', [StudyGroupController::class, 'attachLevel'])
    ->name('study_groups.levels.store');
Route::delete('/study-groups/{group}/levels/{level}', [StudyGroupController::class, 'detachLevel'])
    ->name('study_groups.levels.destroy');
Route::post('/study-groups/{group}/buckets', [StudyGroupController::class, 'saveBucket'])
    ->name('study_groups.buckets.store');
Route::delete('/study-groups/{group}/buckets/{level}/{bucketCode}', [StudyGroupController::class, 'destroyBucket'])
    ->name('study_groups.buckets.destroy');
Route::post('/study-groups/{group}/subjects', [StudyGroupController::class, 'saveSubject'])
    ->name('study_groups.subjects.store');
Route::delete('/study-groups/{group}/subjects/{level}/{subject}', [StudyGroupController::class, 'removeSubject'])
    ->name('study_groups.subjects.destroy');

// SCR-ACD-008: Subjects
Route::get('/subjects', [SubjectController::class, 'index'])
    ->name('subjects.index');
Route::post('/subjects', [SubjectController::class, 'store'])
    ->name('subjects.store');
Route::put('/subjects/{subject}', [SubjectController::class, 'update'])
    ->name('subjects.update');
Route::post('/subjects/{subject}/deactivate', [SubjectController::class, 'deactivate'])
    ->name('subjects.deactivate');
