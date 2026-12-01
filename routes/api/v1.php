<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\ChangePasswordController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MyClassController;
use App\Http\Controllers\Api\V1\StudyProgramLookupController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserImportController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Support\Facades\Route;

// Publik
Route::get('health', HealthController::class)->name('health');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

// Harus login (Sanctum: cookie session untuk Blade, token bila nanti dibutuhkan)
Route::middleware(['auth:sanctum', EnsurePasswordIsChanged::class])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('me', MeController::class)->name('me');
    Route::put('me/password', ChangePasswordController::class)->name('me.password');

    Route::middleware('role:dosen|mahasiswa')->prefix('my-classes')->name('my-classes.')->group(function () {
        Route::get('/', [MyClassController::class, 'index'])->name('index');
        Route::get('/{course_offering}', [MyClassController::class, 'show'])->name('show');
    });

    // Manajemen pengguna (permission "manage users"; cakupan prodi diatur UserPolicy)
    Route::middleware('can:manage users')->group(function () {
        Route::get('study-programs', StudyProgramLookupController::class)->name('study-programs.index');

        Route::post('users/import', UserImportController::class.'@store')->middleware('throttle:uploads')->name('users.import');
        Route::apiResource('users', UserController::class)->names('users');
        Route::post('users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    });
});

require __DIR__.'/academic.php';
