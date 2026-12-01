<?php

use App\Http\Controllers\Web\Admin\AcademicYearController;
use App\Http\Controllers\Web\Admin\SemesterController;
use App\Http\Controllers\Web\Admin\StudyProgramController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Support\Facades\Route;

/*
| Halaman admin data akademik. Dimuat dari routes/web.php dengan satu baris:
|     require __DIR__.'/admin-academic.php';
*/
Route::middleware(['auth', EnsurePasswordIsChanged::class])->group(function () {
    Route::middleware('can:manage academic data')->group(function () {
        Route::prefix('admin/tahun-akademik')->name('admin.academic-years.')->group(function () {
            Route::get('/', [AcademicYearController::class, 'index'])->name('index');
            Route::get('/tambah', [AcademicYearController::class, 'create'])->name('create');
            Route::post('/', [AcademicYearController::class, 'store'])->name('store');
            Route::get('/{academic_year}/ubah', [AcademicYearController::class, 'edit'])->name('edit');
            Route::put('/{academic_year}', [AcademicYearController::class, 'update'])->name('update');
            Route::delete('/{academic_year}', [AcademicYearController::class, 'destroy'])->name('destroy');
            Route::post('/{academic_year}/aktifkan', [AcademicYearController::class, 'activate'])->name('activate');
        });

        Route::prefix('admin/semester')->name('admin.semesters.')->group(function () {
            Route::get('/', [SemesterController::class, 'index'])->name('index');
            Route::get('/tambah', [SemesterController::class, 'create'])->name('create');
            Route::post('/', [SemesterController::class, 'store'])->name('store');
            Route::get('/{semester}/ubah', [SemesterController::class, 'edit'])->name('edit');
            Route::put('/{semester}', [SemesterController::class, 'update'])->name('update');
            Route::delete('/{semester}', [SemesterController::class, 'destroy'])->name('destroy');
            Route::post('/{semester}/aktifkan', [SemesterController::class, 'activate'])->name('activate');
        });
    });

    Route::middleware('can:manage study programs')->prefix('admin/prodi')->name('admin.study-programs.')->group(function () {
        Route::get('/', [StudyProgramController::class, 'index'])->name('index');
        Route::get('/tambah', [StudyProgramController::class, 'create'])->name('create');
        Route::post('/', [StudyProgramController::class, 'store'])->name('store');
        Route::get('/{study_program}/ubah', [StudyProgramController::class, 'edit'])->name('edit');
        Route::put('/{study_program}', [StudyProgramController::class, 'update'])->name('update');
        Route::delete('/{study_program}', [StudyProgramController::class, 'destroy'])->name('destroy');
    });
});
