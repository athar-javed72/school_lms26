<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Academic\Http\Controllers\App\AcademicClassController;
use Modules\Academic\Http\Controllers\App\AcademicOnboardingController;
use Modules\Academic\Http\Controllers\App\AcademicSessionController;
use Modules\Academic\Http\Controllers\App\ClassSubjectController;
use Modules\Academic\Http\Controllers\App\EducationLevelController;
use Modules\Academic\Http\Controllers\App\SectionController;
use Modules\Academic\Http\Controllers\App\SessionContextController;
use Modules\Academic\Http\Controllers\App\SessionWizardController;
use Modules\Academic\Http\Controllers\App\StudyGroupController;
use Modules\Academic\Http\Controllers\App\SubjectController;
use Modules\Academic\Http\Controllers\App\TeachingGroupController;

// Session context switcher (topbar)
Route::post('/session-context/switch', SessionContextController::class)
    ->name('session_context.switch');

// Onboarding step: academic defaults (SCR-ORG-001)
Route::get('/onboarding/academic-defaults', [AcademicOnboardingController::class, 'show'])
    ->name('onboarding.show');
Route::post('/onboarding/academic-defaults', [AcademicOnboardingController::class, 'store'])
    ->name('onboarding.store');

// SCR-ACD-003: New session wizard (must precede /sessions/{session} routes)
Route::get('/sessions/wizard', [SessionWizardController::class, 'show'])
    ->name('sessions.wizard');
Route::post('/sessions/wizard/step-1', [SessionWizardController::class, 'stepOne'])
    ->name('sessions.wizard.step1');
Route::post('/sessions/wizard/preview', [SessionWizardController::class, 'preview'])
    ->name('sessions.wizard.preview');
Route::post('/sessions/wizard/run', [SessionWizardController::class, 'run'])
    ->name('sessions.wizard.run');

// SCR-ACD-001, SCR-ACD-002, SCR-ACD-004, SCR-ACD-005: Sessions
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
Route::get('/sessions/{session}/close', [AcademicSessionController::class, 'showClose'])
    ->name('sessions.close');
Route::post('/sessions/{session}/close', [AcademicSessionController::class, 'close'])
    ->name('sessions.close.store');

// SCR-ACD-009, SCR-ACD-010: Classes
Route::get('/classes', [AcademicClassController::class, 'index'])
    ->name('classes.index');
Route::post('/classes', [AcademicClassController::class, 'store'])
    ->name('classes.store');
Route::get('/classes/{academicClass}', [AcademicClassController::class, 'show'])
    ->name('classes.show');
Route::put('/classes/{academicClass}', [AcademicClassController::class, 'update'])
    ->name('classes.update');
Route::post('/classes/{academicClass}/deactivate', [AcademicClassController::class, 'deactivate'])
    ->name('classes.deactivate');
Route::post('/classes/{academicClass}/reactivate', [AcademicClassController::class, 'reactivate'])
    ->name('classes.reactivate');

// SCR-ACD-011: Sections
Route::get('/sections', [SectionController::class, 'index'])
    ->name('sections.index');
Route::post('/classes/{academicClass}/sections', [SectionController::class, 'store'])
    ->name('sections.store');
Route::put('/sections/{section}', [SectionController::class, 'update'])
    ->name('sections.update');
Route::post('/sections/{section}/deactivate', [SectionController::class, 'deactivate'])
    ->name('sections.deactivate');
Route::post('/sections/{section}/reactivate', [SectionController::class, 'reactivate'])
    ->name('sections.reactivate');

// SCR-ACD-012: Class subjects grid
Route::get('/classes/{academicClass}/subjects', [ClassSubjectController::class, 'edit'])
    ->name('class_subjects.edit');
Route::post('/classes/{academicClass}/subjects', [ClassSubjectController::class, 'store'])
    ->name('class_subjects.store');
Route::put('/classes/{academicClass}/subjects/{subject}', [ClassSubjectController::class, 'update'])
    ->name('class_subjects.update');
Route::delete('/classes/{academicClass}/subjects/{subject}', [ClassSubjectController::class, 'destroy'])
    ->name('class_subjects.destroy');

// SCR-ACD-015, SCR-ACD-016: Teaching groups
Route::get('/teaching-groups', [TeachingGroupController::class, 'index'])
    ->name('teaching_groups.index');
Route::post('/classes/{academicClass}/teaching-groups', [TeachingGroupController::class, 'store'])
    ->name('teaching_groups.store');
Route::get('/teaching-groups/{teachingGroup}', [TeachingGroupController::class, 'show'])
    ->name('teaching_groups.show');
Route::put('/teaching-groups/{teachingGroup}', [TeachingGroupController::class, 'update'])
    ->name('teaching_groups.update');
Route::post('/teaching-groups/{teachingGroup}/deactivate', [TeachingGroupController::class, 'deactivate'])
    ->name('teaching_groups.deactivate');
Route::post('/teaching-groups/{teachingGroup}/reactivate', [TeachingGroupController::class, 'reactivate'])
    ->name('teaching_groups.reactivate');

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
