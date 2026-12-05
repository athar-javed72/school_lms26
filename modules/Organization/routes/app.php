<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Organization\Http\Controllers\App\BankAccountController;
use Modules\Organization\Http\Controllers\App\BranchController;
use Modules\Organization\Http\Controllers\App\DepartmentController;
use Modules\Organization\Http\Controllers\App\InstitutionController;
use Modules\Organization\Http\Controllers\App\OnboardingController;
use Modules\Organization\Http\Controllers\App\ProfileController;
use Modules\Organization\Http\Controllers\App\RoomController;
use Modules\Organization\Http\Controllers\App\ShiftController;
use Modules\Organization\Http\Controllers\App\StructureController;

Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
Route::post('onboarding/profile', [OnboardingController::class, 'profile'])->name('onboarding.profile');
Route::post('onboarding/single-school', [OnboardingController::class, 'singleSchool'])->name('onboarding.single_school');
Route::post('onboarding/shift', [OnboardingController::class, 'shift'])->name('onboarding.shift');

Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

Route::get('structure', [StructureController::class, 'show'])->name('structure.show');

Route::get('institutions', [InstitutionController::class, 'index'])->name('institutions.index');
Route::post('institutions', [InstitutionController::class, 'store'])->name('institutions.store');
Route::put('institutions/{institution}', [InstitutionController::class, 'update'])->name('institutions.update');

Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
Route::get('branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
Route::put('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
Route::get('branches/{branch}/deactivate', [BranchController::class, 'deactivate'])->name('branches.deactivate');
Route::post('branches/{branch}/deactivate', [BranchController::class, 'destroy'])->name('branches.deactivate.store');

Route::get('bank-accounts', [BankAccountController::class, 'index'])->name('bank_accounts.index');
Route::post('bank-accounts', [BankAccountController::class, 'store'])->name('bank_accounts.store');
Route::put('bank-accounts/{bank_account}', [BankAccountController::class, 'update'])->name('bank_accounts.update');

Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
Route::put('shifts/{shift}', [ShiftController::class, 'update'])->name('shifts.update');

Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
Route::post('rooms', [RoomController::class, 'store'])->name('rooms.store');
Route::put('rooms/{room}', [RoomController::class, 'update'])->name('rooms.update');
