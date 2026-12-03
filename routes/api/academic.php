<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\ClassSessionController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\CourseOfferingController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\OfferingLecturerController;
use App\Http\Controllers\Api\V1\OfferingScheduleController;
use App\Http\Controllers\Api\V1\SemesterController;
use App\Http\Controllers\Api\V1\StudyProgramController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Support\Facades\Route;

/*
| API data akademik. Dimuat dari routes/api/v1.php dengan satu baris (prefix /api/v1 dan nama api.v1.* ikut):
|     require __DIR__.'/academic.php';
*/
Route::middleware(['auth:sanctum', EnsurePasswordIsChanged::class])->group(function () {
    Route::get('sessions/{class_session}/attendance', [AttendanceController::class, 'index'])->name('sessions.attendance.index');
    Route::put('sessions/{class_session}/attendance', [AttendanceController::class, 'update'])->name('sessions.attendance.update');
    Route::post('sessions/{class_session}/attendance/mark-all-present', [AttendanceController::class, 'markAllPresent'])
        ->name('sessions.attendance.mark-all-present');

    Route::prefix('course-offerings/{course_offering}/sessions')->name('course-offerings.sessions.')->group(function () {
        Route::get('/', [ClassSessionController::class, 'index'])->name('index');
        Route::post('/', [ClassSessionController::class, 'store'])->name('store');
        Route::post('/generate', [ClassSessionController::class, 'generate'])->name('generate');
        Route::get('/{class_session}', [ClassSessionController::class, 'show'])->name('show');
        Route::put('/{class_session}', [ClassSessionController::class, 'update'])->name('update');
        Route::delete('/{class_session}', [ClassSessionController::class, 'destroy'])->name('destroy');
        Route::post('/{class_session}/status', [ClassSessionController::class, 'status'])->name('status');
    });

    Route::middleware('can:manage academic data')->group(function () {
        Route::apiResource('academic-years', AcademicYearController::class)
            ->parameters(['academic-years' => 'academic_year'])->names('academic-years');
        Route::post('academic-years/{academic_year}/activate', [AcademicYearController::class, 'activate'])->name('academic-years.activate');

        Route::apiResource('semesters', SemesterController::class)
            ->parameters(['semesters' => 'semester'])->names('semesters');
        Route::post('semesters/{semester}/activate', [SemesterController::class, 'activate'])->name('semesters.activate');

        Route::apiResource('courses', CourseController::class);
        Route::apiResource('course-offerings', CourseOfferingController::class);
        Route::post('course-offerings/{course_offering}/lecturers', [OfferingLecturerController::class, 'store'])->name('course-offerings.lecturers.store');
        Route::put('course-offerings/{course_offering}/lecturers/{offering_lecturer}', [OfferingLecturerController::class, 'update'])->name('course-offerings.lecturers.update');
        Route::delete('course-offerings/{course_offering}/lecturers/{offering_lecturer}', [OfferingLecturerController::class, 'destroy'])->name('course-offerings.lecturers.destroy');

        Route::get('course-offerings/{course_offering}/schedules', [OfferingScheduleController::class, 'index'])->name('course-offerings.schedules.index');
        Route::post('course-offerings/{course_offering}/schedules', [OfferingScheduleController::class, 'store'])->name('course-offerings.schedules.store');
        Route::put('course-offerings/{course_offering}/schedules/{offering_schedule}', [OfferingScheduleController::class, 'update'])->name('course-offerings.schedules.update');
        Route::delete('course-offerings/{course_offering}/schedules/{offering_schedule}', [OfferingScheduleController::class, 'destroy'])->name('course-offerings.schedules.destroy');

        Route::get('course-offerings/{course_offering}/enrollments', [EnrollmentController::class, 'index'])->name('course-offerings.enrollments.index');
        Route::post('course-offerings/{course_offering}/enrollments', [EnrollmentController::class, 'store'])->name('course-offerings.enrollments.store');
        Route::put('course-offerings/{course_offering}/enrollments/{enrollment}', [EnrollmentController::class, 'update'])->name('course-offerings.enrollments.update');
        Route::delete('course-offerings/{course_offering}/enrollments/{enrollment}', [EnrollmentController::class, 'destroy'])->name('course-offerings.enrollments.destroy');
    });

    // GET /study-programs (daftar untuk dropdown) sudah ada di v1.php, jadi tanpa index di sini.
    Route::middleware('can:manage study programs')->group(function () {
        Route::apiResource('study-programs', StudyProgramController::class)->except('index')
            ->parameters(['study-programs' => 'study_program'])->names('study-programs');
    });
});
