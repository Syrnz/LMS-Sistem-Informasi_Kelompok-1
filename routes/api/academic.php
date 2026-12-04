<?php

use App\Http\Controllers\Api\V1\AcademicYearController;
use App\Http\Controllers\Api\V1\AssignmentController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\ClassSessionController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\CourseOfferingAttendanceReportController;
use App\Http\Controllers\Api\V1\CourseOfferingController;
use App\Http\Controllers\Api\V1\EnrollmentController;
use App\Http\Controllers\Api\V1\MyAttendanceController;
use App\Http\Controllers\Api\V1\OfferingLecturerController;
use App\Http\Controllers\Api\V1\OfferingScheduleController;
use App\Http\Controllers\Api\V1\QuizAttemptController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\QuizQuestionController;
use App\Http\Controllers\Api\V1\SemesterController;
use App\Http\Controllers\Api\V1\StudyProgramController;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\Api\V1\SubmissionGradingController;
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
    Route::post('sessions/{class_session}/attendance/open', [AttendanceController::class, 'open'])->name('sessions.attendance.open');
    Route::post('sessions/{class_session}/attendance/close', [AttendanceController::class, 'close'])->name('sessions.attendance.close');
    Route::post('sessions/{class_session}/attendance/regenerate-code', [AttendanceController::class, 'regenerateCode'])
        ->name('sessions.attendance.regenerate-code');
    Route::put('sessions/{class_session}/attendance/mode', [AttendanceController::class, 'updateMode'])
        ->name('sessions.attendance.mode');
    Route::get('sessions/{class_session}/attendance/count', [AttendanceController::class, 'checkinCount'])
        ->name('sessions.attendance.count');

    Route::get('course-offerings/{course_offering}/attendance/report', [CourseOfferingAttendanceReportController::class, 'index'])
        ->name('course-offerings.attendance-report.index');
    Route::get('course-offerings/{course_offering}/attendance/report.csv', [CourseOfferingAttendanceReportController::class, 'export'])
        ->name('course-offerings.attendance-report.export');

    Route::middleware('role:mahasiswa')->prefix('my-classes/{course_offering}')->group(function () {
        Route::get('assignments', [AssignmentController::class, 'myClassIndex'])
            ->name('my-classes.assignments.index');
        Route::get('attendance', [MyAttendanceController::class, 'show'])
            ->name('my-classes.attendance.show');
        Route::post('sessions/{class_session}/check-in', [MyAttendanceController::class, 'checkIn'])
            ->middleware('throttle:attendance-checkin')
            ->scopeBindings()
            ->name('my-classes.sessions.check-in');
    });

    Route::prefix('course-offerings/{course_offering}/sessions')->name('course-offerings.sessions.')->group(function () {
        Route::get('/', [ClassSessionController::class, 'index'])->name('index');
        Route::post('/', [ClassSessionController::class, 'store'])->name('store');
        Route::post('/generate', [ClassSessionController::class, 'generate'])->name('generate');
        Route::get('/{class_session}', [ClassSessionController::class, 'show'])->name('show');
        Route::put('/{class_session}', [ClassSessionController::class, 'update'])->name('update');
        Route::delete('/{class_session}', [ClassSessionController::class, 'destroy'])->name('destroy');
        Route::post('/{class_session}/status', [ClassSessionController::class, 'status'])->name('status');
    });

    Route::get('course-offerings/{course_offering}/quizzes', [QuizController::class, 'index'])
        ->name('course-offerings.quizzes.index');
    Route::post('course-offerings/{course_offering}/quizzes', [QuizController::class, 'store'])
        ->name('course-offerings.quizzes.store');
    Route::get('quizzes/{quiz}', [QuizController::class, 'show'])->name('quizzes.show');
    Route::put('quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
    Route::delete('quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');
    Route::post('quizzes/{quiz}/publish', [QuizController::class, 'publish'])->name('quizzes.publish');
    Route::post('quizzes/{quiz}/close', [QuizController::class, 'close'])->name('quizzes.close');
    Route::post('quizzes/{quiz}/questions/reorder', [QuizQuestionController::class, 'reorder'])
        ->name('quizzes.questions.reorder');
    Route::post('quizzes/{quiz}/questions', [QuizQuestionController::class, 'store'])
        ->name('quizzes.questions.store');
    Route::put('quiz-questions/{quiz_question}', [QuizQuestionController::class, 'update'])
        ->name('quiz-questions.update');
    Route::delete('quiz-questions/{quiz_question}', [QuizQuestionController::class, 'destroy'])
        ->name('quiz-questions.destroy');

    Route::middleware('role:mahasiswa')->group(function () {
        Route::post('quizzes/{quiz}/attempts', [QuizAttemptController::class, 'start'])
            ->name('quizzes.attempts.store');
        Route::get('quiz-attempts/{quiz_attempt}', [QuizAttemptController::class, 'show'])
            ->name('quiz-attempts.show');
        Route::put('quiz-attempts/{quiz_attempt}/answers', [QuizAttemptController::class, 'saveAnswer'])
            ->name('quiz-attempts.answers.update');
        Route::post('quiz-attempts/{quiz_attempt}/submit', [QuizAttemptController::class, 'submit'])
            ->name('quiz-attempts.submit');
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

    Route::prefix('course-offerings/{course_offering}/assignments')->name('course-offerings.assignments.')->group(function () {
        Route::get('/', [AssignmentController::class, 'index'])->name('index');
        Route::post('/', [AssignmentController::class, 'store'])->name('store');
    });
    Route::get('assignments/{assignment}/my-submission', [SubmissionController::class, 'show'])
        ->middleware('role:mahasiswa')->name('assignments.my-submission');
    Route::post('assignments/{assignment}/submissions', [SubmissionController::class, 'store'])
        ->middleware(['role:mahasiswa', 'throttle:uploads'])->name('assignments.submissions.store');
    Route::get('assignments/{assignment}/submissions', [SubmissionGradingController::class, 'index'])
        ->name('assignments.submissions.index');
    Route::put('assignments/{assignment}/submissions/grades', [SubmissionGradingController::class, 'gradeMany'])
        ->name('assignments.submissions.grades');
    Route::get('assignment-submissions/{assignment_submission}', [SubmissionGradingController::class, 'show'])
        ->name('assignment-submissions.show');
    Route::put('assignment-submissions/{assignment_submission}/grade', [SubmissionGradingController::class, 'grade'])
        ->name('assignment-submissions.grade');
    Route::get('course-offerings/{course_offering}/assignment-report', [SubmissionGradingController::class, 'report'])
        ->name('course-offerings.assignment-report.index');
    Route::get('course-offerings/{course_offering}/assignment-report.csv', [SubmissionGradingController::class, 'exportReport'])
        ->name('course-offerings.assignment-report.export');
    Route::post('assignments/{assignment}/publish', [AssignmentController::class, 'publish'])->name('assignments.publish');
    Route::post('assignments/{assignment}/unpublish', [AssignmentController::class, 'unpublish'])->name('assignments.unpublish');
    Route::apiResource('assignments', AssignmentController::class)->only(['show', 'update', 'destroy']);

    // GET /study-programs (daftar untuk dropdown) sudah ada di v1.php, jadi tanpa index di sini.
    Route::middleware('can:manage study programs')->group(function () {
        Route::apiResource('study-programs', StudyProgramController::class)->except('index')
            ->parameters(['study-programs' => 'study_program'])->names('study-programs');
    });
});
