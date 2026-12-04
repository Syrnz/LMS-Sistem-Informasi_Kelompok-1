<?php

use App\Http\Controllers\Web\Admin\AcademicYearController;
use App\Http\Controllers\Web\Admin\CourseController;
use App\Http\Controllers\Web\Admin\CourseOfferingController;
use App\Http\Controllers\Web\Admin\EnrollmentController;
use App\Http\Controllers\Web\Admin\OfferingScheduleController;
use App\Http\Controllers\Web\Admin\SemesterController;
use App\Http\Controllers\Web\Admin\StudyProgramController;
use App\Http\Controllers\Web\AssignmentController;
use App\Http\Controllers\Web\AssignmentReportController;
use App\Http\Controllers\Web\AttendanceController;
use App\Http\Controllers\Web\AttendanceReportController;
use App\Http\Controllers\Web\ClassSessionController;
use App\Http\Controllers\Web\SubmissionGradingController;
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

        Route::prefix('admin/mata-kuliah')->name('admin.courses.')->group(function () {
            Route::get('/', [CourseController::class, 'index'])->name('index');
            Route::get('/tambah', [CourseController::class, 'create'])->name('create');
            Route::post('/', [CourseController::class, 'store'])->name('store');
            Route::get('/{course}/ubah', [CourseController::class, 'edit'])->name('edit');
            Route::put('/{course}', [CourseController::class, 'update'])->name('update');
            Route::delete('/{course}', [CourseController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('admin/kelas')->name('admin.course-offerings.')->group(function () {
            Route::get('/', [CourseOfferingController::class, 'index'])->name('index');
            Route::get('/tambah', [CourseOfferingController::class, 'create'])->name('create');
            Route::post('/', [CourseOfferingController::class, 'store'])->name('store');
            Route::post('/{course_offering}/tugas', [AssignmentController::class, 'store'])->name('assignments.store');
            Route::put('/{course_offering}/tugas/{assignment}', [AssignmentController::class, 'update'])->name('assignments.update');
            Route::delete('/{course_offering}/tugas/{assignment}', [AssignmentController::class, 'destroy'])->name('assignments.destroy');
            Route::post('/{course_offering}/tugas/{assignment}/terbitkan', [AssignmentController::class, 'publish'])->name('assignments.publish');
            Route::post('/{course_offering}/tugas/{assignment}/tarik', [AssignmentController::class, 'unpublish'])->name('assignments.unpublish');
            Route::get('/{course_offering}/tugas/{assignment}/penilaian', [SubmissionGradingController::class, 'index'])->name('submissions.index');
            Route::put('/{course_offering}/tugas/{assignment}/penilaian/massal', [SubmissionGradingController::class, 'gradeMany'])->name('submissions.grade-many');
            Route::get('/{course_offering}/tugas/{assignment}/penilaian/pengumpulan/{assignment_submission}', [SubmissionGradingController::class, 'show'])->name('submissions.show');
            Route::put('/{course_offering}/tugas/{assignment}/penilaian/pengumpulan/{assignment_submission}', [SubmissionGradingController::class, 'grade'])->name('submissions.grade');
            Route::get('/{course_offering}/rekap-tugas', [AssignmentReportController::class, 'show'])->name('assignment-report.show');
            Route::get('/{course_offering}/rekap-tugas.csv', [AssignmentReportController::class, 'download'])->name('assignment-report.download');
            Route::get('/{course_offering}/ubah', [CourseOfferingController::class, 'edit'])->name('edit');
            Route::put('/{course_offering}', [CourseOfferingController::class, 'update'])->name('update');
            Route::delete('/{course_offering}', [CourseOfferingController::class, 'destroy'])->name('destroy');
            Route::get('/{course_offering}', [CourseOfferingController::class, 'show'])->name('show');
            Route::get('/{course_offering}/rekap-presensi', [AttendanceReportController::class, 'show'])->name('attendance-report.show');
            Route::get('/{course_offering}/rekap-presensi.csv', [AttendanceReportController::class, 'download'])->name('attendance-report.download');
            Route::post('/{course_offering}/dosen', [CourseOfferingController::class, 'assignLecturer'])->name('lecturers.store');
            Route::put('/{course_offering}/dosen/{offering_lecturer}', [CourseOfferingController::class, 'updateLecturerRole'])->name('lecturers.update');
            Route::delete('/{course_offering}/dosen/{offering_lecturer}', [CourseOfferingController::class, 'removeLecturer'])->name('lecturers.destroy');
            Route::post('/{course_offering}/jadwal', [OfferingScheduleController::class, 'store'])->name('schedules.store');
            Route::put('/{course_offering}/jadwal/{offering_schedule}', [OfferingScheduleController::class, 'update'])->name('schedules.update');
            Route::delete('/{course_offering}/jadwal/{offering_schedule}', [OfferingScheduleController::class, 'destroy'])->name('schedules.destroy');
            Route::post('/{course_offering}/pertemuan', [ClassSessionController::class, 'store'])->name('sessions.store');
            Route::put('/{course_offering}/pertemuan/{class_session}', [ClassSessionController::class, 'update'])->name('sessions.update');
            Route::delete('/{course_offering}/pertemuan/{class_session}', [ClassSessionController::class, 'destroy'])->name('sessions.destroy');
            Route::post('/{course_offering}/pertemuan/{class_session}/status', [ClassSessionController::class, 'status'])->name('sessions.status');
            Route::post('/{course_offering}/pertemuan/buat-dari-jadwal', [ClassSessionController::class, 'generate'])->name('sessions.generate');
            Route::get('/{course_offering}/pertemuan/{class_session}/presensi', [AttendanceController::class, 'show'])
                ->scopeBindings()->name('sessions.attendance.show');
            Route::put('/{course_offering}/pertemuan/{class_session}/presensi', [AttendanceController::class, 'update'])
                ->scopeBindings()->name('sessions.attendance.update');
            Route::post('/{course_offering}/pertemuan/{class_session}/presensi/tandai-semua-hadir', [AttendanceController::class, 'markAllPresent'])
                ->scopeBindings()->name('sessions.attendance.mark-all-present');
            Route::post('/{course_offering}/pertemuan/{class_session}/presensi/open', [AttendanceController::class, 'open'])
                ->scopeBindings()->name('sessions.attendance.open');
            Route::post('/{course_offering}/pertemuan/{class_session}/presensi/close', [AttendanceController::class, 'close'])
                ->scopeBindings()->name('sessions.attendance.close');
            Route::post('/{course_offering}/pertemuan/{class_session}/presensi/ganti-kode', [AttendanceController::class, 'regenerateCode'])
                ->scopeBindings()->name('sessions.attendance.regenerate-code');
            Route::put('/{course_offering}/pertemuan/{class_session}/presensi/mode', [AttendanceController::class, 'updateMode'])
                ->scopeBindings()->name('sessions.attendance.mode');
            Route::get('/{course_offering}/pertemuan/{class_session}/presensi/count', [AttendanceController::class, 'checkinCount'])
                ->scopeBindings()->name('sessions.attendance.count');
            Route::get('/{course_offering}/mahasiswa-tersedia', [EnrollmentController::class, 'available'])->name('students.available');
            Route::post('/{course_offering}/peserta/pratinjau', [EnrollmentController::class, 'preview'])->name('enrollments.preview');
            Route::post('/{course_offering}/peserta/status-massal', [EnrollmentController::class, 'bulkUpdate'])->name('enrollments.bulk-update');
            Route::post('/{course_offering}/peserta', [EnrollmentController::class, 'store'])->name('enrollments.store');
            Route::put('/{course_offering}/peserta/{enrollment}', [EnrollmentController::class, 'update'])->name('enrollments.update');
            Route::delete('/{course_offering}/peserta/{enrollment}', [EnrollmentController::class, 'destroy'])->name('enrollments.destroy');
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
