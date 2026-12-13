<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\InternalCronController;
use App\Http\Controllers\Web\Admin\AnnouncementController;
use App\Http\Controllers\Web\Admin\EventController;
use App\Http\Controllers\Web\Admin\GradeScaleController;
use App\Http\Controllers\Web\Admin\UserController as AdminUserController;
use App\Http\Controllers\Web\Admin\UserImportController as AdminUserImportController;
use App\Http\Controllers\Web\AssessmentItemController;
use App\Http\Controllers\Web\AssessmentScoreController;
use App\Http\Controllers\Web\AssignmentController;
use App\Http\Controllers\Web\AssignmentReportController;
use App\Http\Controllers\Web\AssignmentSubmissionController;
use App\Http\Controllers\Web\AttendanceController;
use App\Http\Controllers\Web\AttendanceHubController;
use App\Http\Controllers\Web\AttendanceReportController;
use App\Http\Controllers\Web\Auth\ChangePasswordController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\ClassSessionController;
use App\Http\Controllers\Web\CourseSectionController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DiscussionController;
use App\Http\Controllers\Web\DiscussionHubController;
use App\Http\Controllers\Web\FinalGradeController;
use App\Http\Controllers\Web\GradebookController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\LearningMaterialController;
use App\Http\Controllers\Web\MediaController;
use App\Http\Controllers\Web\MyAttendanceController;
use App\Http\Controllers\Web\MyClassController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\PublicMediaController;
use App\Http\Controllers\Web\QuizController;
use App\Http\Controllers\Web\QuizGradingController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\SubmissionGradingController;
use App\Http\Middleware\AuthorizeCronSecret;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Publik: landing page prodi (event, seminar, pengumuman)
Route::get('/', [LandingController::class, 'index'])->name('landing');

// Publik terbatas: hanya gambar sampul/poster yang tampil di landing (redirect ke signed URL).
Route::get('/media-publik/{media_file}', [PublicMediaController::class, 'show'])
    ->middleware('throttle:public-media')
    ->name('media.public');

// Kesehatan aplikasi pasca-deploy (tanpa rahasia).
Route::get('/health', HealthController::class)
    ->middleware('throttle:health')
    ->name('health');

// Cron harian (Vercel Cron mengirim Authorization: Bearer <CRON_SECRET>).
Route::get('/internal/cron/housekeeping', [InternalCronController::class, 'housekeeping'])
    ->middleware([AuthorizeCronSecret::class, 'throttle:internal-cron'])
    ->name('internal.cron.housekeeping');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware(['auth', EnsurePasswordIsChanged::class])->group(function () {
    Route::get('/media/{media_file}', [MediaController::class, 'download'])->name('media.download');
    Route::get('/tugas', [AssignmentController::class, 'index'])->middleware('role:dosen|mahasiswa')->name('assignments.index');
    Route::get('/kuis', [QuizController::class, 'index'])->name('quizzes.index');

    Route::prefix('kelas-saya/{course_offering}/kuis')->name('my-classes.quizzes.')->group(function () {
        Route::get('/', [QuizController::class, 'classIndex'])->name('index');
        Route::post('/', [QuizController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::get('/{quiz}', [QuizController::class, 'show'])->name('show');
        Route::middleware('role:mahasiswa')->group(function () {
            Route::post('/{quiz}/kerjakan', [QuizController::class, 'startAttempt'])->name('start');
            Route::get('/{quiz}/kerjakan/{attempt}', [QuizController::class, 'takeAttempt'])->name('take');
            Route::put('/{quiz}/kerjakan/{attempt}/soal/{question}', [QuizController::class, 'saveAnswer'])
                ->name('answers.update');
            Route::post('/{quiz}/kerjakan/{attempt}/kumpulkan', [QuizController::class, 'submitAttempt'])
                ->name('submit');
            Route::get('/{quiz}/hasil/{attempt}', [QuizController::class, 'result'])->name('result');
        });
        Route::put('/{quiz}', [QuizController::class, 'update'])->name('update');
        Route::delete('/{quiz}', [QuizController::class, 'destroy'])->name('destroy');
        Route::post('/{quiz}/terbitkan', [QuizController::class, 'publish'])->name('publish');
        Route::post('/{quiz}/tutup', [QuizController::class, 'close'])->name('close');
        Route::post('/{quiz}/soal/urutkan', [QuizController::class, 'reorderQuestions'])->name('questions.reorder');
        Route::post('/{quiz}/soal', [QuizController::class, 'storeQuestion'])
            ->middleware('throttle:uploads')->name('questions.store');
        Route::put('/{quiz}/soal/{question}', [QuizController::class, 'updateQuestion'])
            ->middleware('throttle:uploads')->name('questions.update');
        Route::delete('/{quiz}/soal/{question}', [QuizController::class, 'destroyQuestion'])->name('questions.destroy');

        Route::prefix('/{quiz}/penilaian')->name('grading.')->group(function () {
            Route::get('/', [QuizGradingController::class, 'index'])->name('index');
            Route::get('/rekap', [QuizGradingController::class, 'report'])->name('report');
            Route::get('/rekap.csv', [QuizGradingController::class, 'downloadCsv'])->name('report.csv');
            Route::get('/{quiz_attempt}', [QuizGradingController::class, 'showAttempt'])->name('show');
            Route::put('/{quiz_attempt}/jawab/{quiz_answer}', [QuizGradingController::class, 'gradeAnswer'])->name('grade');
            Route::put('/{quiz_attempt}/massal', [QuizGradingController::class, 'gradeMany'])->name('grade-many');
        });
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifikasi/tandai-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])->name('notifications.open');
    Route::middleware('role:mahasiswa')->get('/nilai', [FinalGradeController::class, 'index'])->name('final-grades.index');
    Route::get('/pengumuman', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/kegiatan', [EventController::class, 'index'])->name('events.index');

    Route::get('/profil', [ProfileController::class, 'show'])->name('profile.show');
    Route::redirect('/profile', '/profil', 301);

    Route::middleware('role:dosen|mahasiswa')->group(function () {
        Route::get('/presensi', [AttendanceHubController::class, 'index'])->name('attendance.index');
        Route::get('/diskusi', [DiscussionHubController::class, 'index'])->name('discussions.index');
    });

    Route::get('/password/change', [ChangePasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [ChangePasswordController::class, 'update'])->name('password.change.update');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware('role:dosen|mahasiswa')->prefix('kelas-saya')->name('my-classes.')->group(function () {
        Route::get('/', [MyClassController::class, 'index'])->name('index');
        Route::middleware('role:mahasiswa')->get('/{course_offering}/riwayat-presensi', [MyAttendanceController::class, 'show'])
            ->name('my-attendance.show');
        Route::middleware('role:dosen')->prefix('{course_offering}')->name('attendance-report.')->group(function () {
            Route::get('/rekap-presensi', [AttendanceReportController::class, 'show'])->name('show');
            Route::get('/rekap-presensi.csv', [AttendanceReportController::class, 'download'])->name('download');
        });
        Route::get('/{course_offering}', [MyClassController::class, 'show'])->name('show');

        Route::prefix('{course_offering}/tugas')->name('assignments.')->group(function () {
            Route::get('/{assignment}', [AssignmentSubmissionController::class, 'show'])
                ->middleware('role:mahasiswa')->name('show');
            Route::post('/{assignment}/kumpulkan', [AssignmentSubmissionController::class, 'store'])
                ->middleware(['role:mahasiswa', 'throttle:uploads'])->name('submit');
            Route::post('/', [AssignmentController::class, 'store'])->middleware('role:dosen')->name('store');
            Route::put('/{assignment}', [AssignmentController::class, 'update'])->middleware('role:dosen')->name('update');
            Route::delete('/{assignment}', [AssignmentController::class, 'destroy'])->middleware('role:dosen')->name('destroy');
            Route::post('/{assignment}/terbitkan', [AssignmentController::class, 'publish'])->middleware('role:dosen')->name('publish');
            Route::post('/{assignment}/tarik', [AssignmentController::class, 'unpublish'])->middleware('role:dosen')->name('unpublish');
        });

        Route::prefix('{course_offering}')->group(function () {
            Route::post('/sessions/{class_session}/check-in', [MyAttendanceController::class, 'checkIn'])
                ->middleware(['role:mahasiswa', 'throttle:attendance-checkin'])
                ->scopeBindings()->name('check-in');
            Route::get('/pertemuan/{class_session}/presensi', [AttendanceController::class, 'show'])
                ->scopeBindings()->name('sessions.attendance.show');
            Route::put('/pertemuan/{class_session}/presensi', [AttendanceController::class, 'update'])
                ->scopeBindings()->name('sessions.attendance.update');
            Route::post('/pertemuan/{class_session}/presensi/tandai-semua-hadir', [AttendanceController::class, 'markAllPresent'])
                ->scopeBindings()->name('sessions.attendance.mark-all-present');
            Route::post('/pertemuan/{class_session}/presensi/open', [AttendanceController::class, 'open'])
                ->scopeBindings()->name('sessions.attendance.open');
            Route::post('/pertemuan/{class_session}/presensi/close', [AttendanceController::class, 'close'])
                ->scopeBindings()->name('sessions.attendance.close');
            Route::post('/pertemuan/{class_session}/presensi/ganti-kode', [AttendanceController::class, 'regenerateCode'])
                ->scopeBindings()->name('sessions.attendance.regenerate-code');
            Route::put('/pertemuan/{class_session}/presensi/mode', [AttendanceController::class, 'updateMode'])
                ->scopeBindings()->name('sessions.attendance.mode');
            Route::get('/pertemuan/{class_session}/presensi/count', [AttendanceController::class, 'checkinCount'])
                ->scopeBindings()->name('sessions.attendance.count');

            Route::post('/pertemuan', [ClassSessionController::class, 'store'])->name('sessions.store');
            Route::put('/pertemuan/{class_session}', [ClassSessionController::class, 'update'])->name('sessions.update');
            Route::delete('/pertemuan/{class_session}', [ClassSessionController::class, 'destroy'])->name('sessions.destroy');
            Route::post('/pertemuan/{class_session}/status', [ClassSessionController::class, 'status'])->name('sessions.status');
            Route::post('/pertemuan/buat-dari-jadwal', [ClassSessionController::class, 'generate'])->name('sessions.generate');

            Route::post('/bagian', [CourseSectionController::class, 'store'])->name('sections.store');
            Route::put('/bagian/{section}', [CourseSectionController::class, 'update'])->name('sections.update');
            Route::delete('/bagian/{section}', [CourseSectionController::class, 'destroy'])->name('sections.destroy');
            Route::post('/bagian/urutkan', [CourseSectionController::class, 'reorder'])->name('sections.reorder');

            Route::post('/materi', [LearningMaterialController::class, 'store'])->middleware('throttle:uploads')->name('materials.store');
            Route::put('/materi/{material}', [LearningMaterialController::class, 'update'])->middleware('throttle:uploads')->name('materials.update');
            Route::delete('/materi/{material}', [LearningMaterialController::class, 'destroy'])->name('materials.destroy');
            Route::post('/materi/{material}/terbitkan', [LearningMaterialController::class, 'publish'])->name('materials.publish');
            Route::post('/materi/{material}/tarik', [LearningMaterialController::class, 'unpublish'])->name('materials.unpublish');
            Route::post('/materi/{material}/arsipkan', [LearningMaterialController::class, 'archive'])->name('materials.archive');
            Route::delete('/materi/{material}/lampiran/{media_file}', [LearningMaterialController::class, 'destroyAttachment'])
                ->name('materials.attachments.destroy');
        });
    });

    Route::prefix('kelas-saya/{course_offering}/diskusi')->name('my-classes.discussions.')->group(function () {
        Route::get('/', [DiscussionController::class, 'index'])->name('index');
        Route::post('/', [DiscussionController::class, 'store'])->middleware('throttle:discussions')->name('store');
        Route::get('/{discussion}', [DiscussionController::class, 'show'])->name('show');
        Route::put('/{discussion}', [DiscussionController::class, 'update'])->name('update');
        Route::delete('/{discussion}', [DiscussionController::class, 'destroy'])->name('destroy');
        Route::post('/{discussion}/tutup', [DiscussionController::class, 'close'])->name('close');
        Route::post('/{discussion}/buka-kembali', [DiscussionController::class, 'reopen'])->name('reopen');
        Route::post('/{discussion}/balasan', [DiscussionController::class, 'storeReply'])
            ->middleware('throttle:discussions')->name('replies.store');
        Route::put('/{discussion}/balasan/{reply}', [DiscussionController::class, 'updateReply'])->name('replies.update');
        Route::delete('/{discussion}/balasan/{reply}', [DiscussionController::class, 'destroyReply'])->name('replies.destroy');
    });

    Route::middleware('role:dosen|admin_prodi|super_admin')->prefix('kelas-saya/{course_offering}')->group(function () {
        Route::get('/rekap-tugas', [AssignmentReportController::class, 'show'])->name('my-classes.assignment-report.show');
        Route::get('/rekap-tugas.csv', [AssignmentReportController::class, 'download'])->name('my-classes.assignment-report.download');
        Route::get('/rekap-kuis', [QuizGradingController::class, 'offeringReport'])->name('my-classes.quizzes-report.show');
        Route::get('/rekap-kuis.csv', [QuizGradingController::class, 'offeringDownloadCsv'])->name('my-classes.quizzes-report.download');
        Route::get('/buku-nilai', [GradebookController::class, 'show'])->name('my-classes.gradebook.show');
        Route::get('/buku-nilai.csv', [GradebookController::class, 'download'])->name('my-classes.gradebook.download');
        Route::post('/nilai-akhir/terbitkan', [FinalGradeController::class, 'publish'])->name('my-classes.final-grades.publish');
        Route::post('/nilai-akhir/cabut', [FinalGradeController::class, 'unpublish'])->name('my-classes.final-grades.unpublish');
        Route::get('/nilai-akhir.csv', [FinalGradeController::class, 'download'])->name('my-classes.final-grades.download');
        Route::prefix('komponen-nilai')->name('my-classes.assessment-items.')->group(function () {
            Route::get('/', [AssessmentItemController::class, 'index'])->name('index');
            Route::post('/', [AssessmentItemController::class, 'store'])->name('store');
            Route::put('/{assessment_item}', [AssessmentItemController::class, 'update'])->name('update');
            Route::delete('/{assessment_item}', [AssessmentItemController::class, 'destroy'])->name('destroy');
            Route::get('/{assessment_item}/nilai', [AssessmentScoreController::class, 'edit'])->name('scores.edit');
            Route::put('/{assessment_item}/nilai', [AssessmentScoreController::class, 'update'])->name('scores.update');
        });
        Route::prefix('tugas/{assignment}/penilaian')->name('my-classes.submissions.')->group(function () {
            Route::get('/', [SubmissionGradingController::class, 'index'])->name('index');
            Route::put('/massal', [SubmissionGradingController::class, 'gradeMany'])->name('grade-many');
            Route::get('/pengumpulan/{assignment_submission}', [SubmissionGradingController::class, 'show'])->name('show');
            Route::put('/pengumpulan/{assignment_submission}', [SubmissionGradingController::class, 'grade'])->name('grade');
        });
    });

    // Administrasi pengguna
    Route::middleware('can:manage users')->prefix('admin/pengguna')->name('admin.users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/tambah', [AdminUserController::class, 'create'])->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');

        // Impor CSV (path statis, aman dari bentrok dengan /{user}/...)
        Route::get('/impor', [AdminUserImportController::class, 'create'])->name('import');
        Route::post('/impor', [AdminUserImportController::class, 'store'])->middleware('throttle:uploads')->name('import.store');
        Route::get('/impor/hasil', [AdminUserImportController::class, 'result'])->name('import.result');
        Route::get('/impor/hasil/sandi', [AdminUserImportController::class, 'credentials'])->name('import.credentials');
        Route::get('/impor/hasil/gagal', [AdminUserImportController::class, 'failures'])->name('import.failures');
        Route::get('/impor/template/{type}', [AdminUserImportController::class, 'template'])->name('import.template');

        Route::get('/{user}/ubah', [AdminUserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
        Route::post('/{user}/pulihkan', [AdminUserController::class, 'restore'])->withTrashed()->name('restore');
        Route::post('/{user}/reset-password', [AdminUserController::class, 'resetPassword'])
            ->middleware('throttle:password-reset-admin')->name('reset-password');
    });

    // Daftar terfilter dengan path sendiri (agar menu sidebar bisa menandai item aktif lewat path).
    Route::middleware('can:manage users')->name('admin.users.')->group(function () {
        Route::get('/admin/mahasiswa', [AdminUserController::class, 'index'])->defaults('role', 'mahasiswa')->name('students');
        Route::get('/admin/dosen', [AdminUserController::class, 'index'])->defaults('role', 'dosen')->name('lecturers');
    });

    Route::middleware('can:manage study programs')->prefix('admin/skala-nilai')->name('admin.grade-scale.')->group(function () {
        Route::get('/', [GradeScaleController::class, 'edit'])->name('edit');
        Route::put('/', [GradeScaleController::class, 'update'])->name('update');
    });

    Route::middleware('can:manage announcements')->prefix('admin/pengumuman')->name('admin.announcements.')->group(function () {
        Route::get('/', [AnnouncementController::class, 'adminIndex'])->name('index');
        Route::get('/tambah', [AnnouncementController::class, 'create'])->name('create');
        Route::post('/', [AnnouncementController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::post('/{announcement}/terbitkan', [AnnouncementController::class, 'publish'])->name('publish');
        Route::get('/{announcement}/ubah', [AnnouncementController::class, 'edit'])->name('edit');
        Route::put('/{announcement}', [AnnouncementController::class, 'update'])->middleware('throttle:uploads')->name('update');
        Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('can:manage events')->prefix('admin/kegiatan')->name('admin.events.')->group(function () {
        Route::get('/', [EventController::class, 'adminIndex'])->name('index');
        Route::get('/tambah', [EventController::class, 'create'])->name('create');
        Route::post('/', [EventController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::post('/{event}/terbitkan', [EventController::class, 'publish'])->name('publish');
        Route::get('/{event}/ubah', [EventController::class, 'edit'])->name('edit');
        Route::put('/{event}', [EventController::class, 'update'])->middleware('throttle:uploads')->name('update');
        Route::delete('/{event}', [EventController::class, 'destroy'])->name('destroy');
    });
    // Laporan akademik lintas kelas (hanya baca). Otorisasi: ReportFilterRequest (ability viewAcademicReports).
    Route::prefix('laporan')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'summary'])->name('summary');
        Route::get('/kelas', [ReportController::class, 'offerings'])->name('offerings');
        Route::get('/mahasiswa-berisiko', [ReportController::class, 'atRiskStudents'])->name('at-risk-students');
        Route::get('/beban-dosen', [ReportController::class, 'lecturerWorkload'])->name('lecturer-workload');
        Route::get('/{report}/export', [ReportController::class, 'export'])->name('export');
    });
});

require __DIR__.'/admin-academic.php';

// Fallback: URL /api/* yang tidak dikenal harus tetap JSON, bukan halaman HTML.
// Memakai semua metode agar path tanpa route (mis. sisa alur email lama) selalu 404.
Route::any('/{fallbackPlaceholder}', function (Request $request) {
    if ($request->is('api/*')) {
        throw new NotFoundHttpException;
    }

    return response()->view('errors.404-page', [], 404);
})->where('fallbackPlaceholder', '.*')->fallback();
