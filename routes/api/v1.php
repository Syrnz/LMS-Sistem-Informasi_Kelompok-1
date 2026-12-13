<?php

use App\Http\Controllers\Api\V1\AssessmentItemController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\ChangePasswordController;
use App\Http\Controllers\Api\V1\CourseSectionController;
use App\Http\Controllers\Api\V1\DiscussionController;
use App\Http\Controllers\Api\V1\DiscussionReplyController;
use App\Http\Controllers\Api\V1\FinalGradeController;
use App\Http\Controllers\Api\V1\GradebookController;
use App\Http\Controllers\Api\V1\GradeScaleController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LearningMaterialController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MyClassController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\QuizAttemptController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\QuizGradingController;
use App\Http\Controllers\Api\V1\QuizQuestionController;
use App\Http\Controllers\Api\V1\ReportController;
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

    Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
    Route::get('me/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('me.notifications.unread-count');
    Route::post('me/notifications/read-all', [NotificationController::class, 'readAll'])->name('me.notifications.read-all');
    Route::post('me/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('me.notifications.read');

    Route::get('grade-scale', [GradeScaleController::class, 'index'])->name('grade-scale.index');
    Route::put('grade-scale', [GradeScaleController::class, 'update'])->name('grade-scale.update');

    Route::middleware('role:dosen|mahasiswa')->prefix('my-classes')->name('my-classes.')->group(function () {
        Route::get('/', [MyClassController::class, 'index'])->name('index');
        Route::get('/{course_offering}', [MyClassController::class, 'show'])->name('show');
    });

    Route::prefix('course-offerings/{course_offering}')->name('course-offerings.')->group(function () {
        Route::get('sections', [CourseSectionController::class, 'index'])->name('sections.index');
        Route::post('sections', [CourseSectionController::class, 'store'])->name('sections.store');
        Route::post('sections/reorder', [CourseSectionController::class, 'reorder'])->name('sections.reorder');
        Route::put('sections/{section}', [CourseSectionController::class, 'update'])->name('sections.update');
        Route::delete('sections/{section}', [CourseSectionController::class, 'destroy'])->name('sections.destroy');

        Route::get('materials', [LearningMaterialController::class, 'index'])->name('materials.index');
        Route::post('materials', [LearningMaterialController::class, 'store'])->middleware('throttle:uploads')->name('materials.store');
        Route::get('materials/{material}', [LearningMaterialController::class, 'show'])->name('materials.show');
        Route::put('materials/{material}', [LearningMaterialController::class, 'update'])->middleware('throttle:uploads')->name('materials.update');
        Route::delete('materials/{material}', [LearningMaterialController::class, 'destroy'])->name('materials.destroy');
        Route::post('materials/{material}/publish', [LearningMaterialController::class, 'publish'])->name('materials.publish');
        Route::post('materials/{material}/unpublish', [LearningMaterialController::class, 'unpublish'])->name('materials.unpublish');
        Route::post('materials/{material}/archive', [LearningMaterialController::class, 'archive'])->name('materials.archive');
        Route::delete('materials/{material}/attachments/{media_file}', [LearningMaterialController::class, 'destroyAttachment'])
            ->name('materials.attachments.destroy');

        Route::get('quizzes', [QuizController::class, 'index'])->name('quizzes.index');
        Route::post('quizzes', [QuizController::class, 'store'])->middleware('throttle:uploads')->name('quizzes.store');

        Route::get('assessment-items', [AssessmentItemController::class, 'index'])->name('assessment-items.index');
        Route::get('assessment-items/sources', [AssessmentItemController::class, 'sources'])->name('assessment-items.sources');
        Route::post('assessment-items', [AssessmentItemController::class, 'store'])->name('assessment-items.store');
        Route::put('assessment-items/{assessment_item}', [AssessmentItemController::class, 'update'])->name('assessment-items.update');
        Route::delete('assessment-items/{assessment_item}', [AssessmentItemController::class, 'destroy'])->name('assessment-items.destroy');
        Route::put('assessment-items/{assessment_item}/scores', [GradebookController::class, 'updateScores'])->name('assessment-items.scores.update');
        Route::get('gradebook', [GradebookController::class, 'index'])->name('gradebook.index');

        Route::get('final-grades', [FinalGradeController::class, 'overview'])->name('final-grades.index');
        Route::post('final-grades/publish', [FinalGradeController::class, 'publish'])->name('final-grades.publish');
        Route::post('final-grades/unpublish', [FinalGradeController::class, 'unpublish'])->name('final-grades.unpublish');

        Route::get('discussions', [DiscussionController::class, 'index'])->name('discussions.index');
        Route::post('discussions', [DiscussionController::class, 'store'])
            ->middleware('throttle:discussions')->name('discussions.store');
    });

    Route::get('discussions/{discussion}', [DiscussionController::class, 'show'])->name('discussions.show');
    Route::put('discussions/{discussion}', [DiscussionController::class, 'update'])->name('discussions.update');
    Route::delete('discussions/{discussion}', [DiscussionController::class, 'destroy'])->name('discussions.destroy');
    Route::post('discussions/{discussion}/close', [DiscussionController::class, 'close'])->name('discussions.close');
    Route::post('discussions/{discussion}/reopen', [DiscussionController::class, 'reopen'])->name('discussions.reopen');

    Route::get('discussions/{discussion}/replies', [DiscussionReplyController::class, 'index'])
        ->name('discussions.replies.index');
    Route::post('discussions/{discussion}/replies', [DiscussionReplyController::class, 'store'])
        ->middleware('throttle:discussions')->name('discussions.replies.store');
    Route::put('discussion-replies/{reply}', [DiscussionReplyController::class, 'update'])
        ->name('discussion-replies.update');
    Route::delete('discussion-replies/{reply}', [DiscussionReplyController::class, 'destroy'])
        ->name('discussion-replies.destroy');

    Route::get('quizzes/{quiz}', [QuizController::class, 'show'])->name('quizzes.show');
    Route::put('quizzes/{quiz}', [QuizController::class, 'update'])->name('quizzes.update');
    Route::delete('quizzes/{quiz}', [QuizController::class, 'destroy'])->name('quizzes.destroy');
    Route::post('quizzes/{quiz}/publish', [QuizController::class, 'publish'])->name('quizzes.publish');
    Route::post('quizzes/{quiz}/close', [QuizController::class, 'close'])->name('quizzes.close');

    Route::get('quizzes/{quiz}/questions', [QuizQuestionController::class, 'index'])->name('quizzes.questions.index');
    Route::get('quizzes/{quiz}/questions/{question}', [QuizQuestionController::class, 'show'])->name('quizzes.questions.show');
    Route::post('quizzes/{quiz}/questions/reorder', [QuizQuestionController::class, 'reorder'])
        ->name('quizzes.questions.reorder');
    Route::post('quizzes/{quiz}/questions', [QuizQuestionController::class, 'store'])
        ->middleware('throttle:uploads')->name('quizzes.questions.store');
    Route::put('quizzes/{quiz}/questions/{question}', [QuizQuestionController::class, 'update'])
        ->middleware('throttle:uploads')->name('quizzes.questions.update');
    Route::delete('quizzes/{quiz}/questions/{question}', [QuizQuestionController::class, 'destroy'])
        ->name('quizzes.questions.destroy');

    Route::get('quizzes/{quiz}/grading/attempts', [QuizGradingController::class, 'index'])
        ->name('quizzes.grading.attempts.index');
    Route::get('quizzes/{quiz}/grading/attempts/{quiz_attempt}', [QuizGradingController::class, 'showAttempt'])
        ->name('quizzes.grading.attempts.show');
    Route::put('quizzes/{quiz}/grading/attempts/{quiz_attempt}/answers/{quiz_answer}', [QuizGradingController::class, 'gradeAnswer'])
        ->name('quizzes.grading.answers.grade');
    Route::put('quizzes/{quiz}/grading/attempts/{quiz_attempt}/grades', [QuizGradingController::class, 'gradeMany'])
        ->name('quizzes.grading.attempts.grade-many');
    Route::get('quizzes/{quiz}/grading/report', [QuizGradingController::class, 'report'])
        ->name('quizzes.grading.report');
    Route::get('quizzes/{quiz}/grading/report.csv', [QuizGradingController::class, 'exportReport'])
        ->name('quizzes.grading.report.export');
    Route::get('course-offerings/{course_offering}/quiz-report', [QuizGradingController::class, 'offeringReport'])
        ->name('course-offerings.quiz-report.index');
    Route::get('course-offerings/{course_offering}/quiz-report.csv', [QuizGradingController::class, 'exportOfferingReport'])
        ->name('course-offerings.quiz-report.export');

    Route::middleware('role:mahasiswa')->group(function () {
        Route::post('quizzes/{quiz}/attempts', [QuizAttemptController::class, 'start'])
            ->name('quizzes.attempts.start');
        Route::get('quiz-attempts/{quiz_attempt}', [QuizAttemptController::class, 'show'])
            ->name('quiz-attempts.show');
        Route::put('quiz-attempts/{quiz_attempt}/answers/{quiz_question}', [QuizAttemptController::class, 'saveAnswer'])
            ->name('quiz-attempts.answers.update');
        Route::post('quiz-attempts/{quiz_attempt}/submit', [QuizAttemptController::class, 'submit'])
            ->name('quiz-attempts.submit');

        Route::get('me/final-grades', [FinalGradeController::class, 'mine'])->name('me.final-grades.index');
        Route::get('me/course-offerings/{course_offering}/final-grade', [FinalGradeController::class, 'showMine'])
            ->name('me.course-offerings.final-grade.show');
    });

    // Laporan akademik lintas kelas (hanya baca). Otorisasi: ReportFilterRequest (ability viewAcademicReports).
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('summary', [ReportController::class, 'summary'])->name('summary');
        Route::get('offerings', [ReportController::class, 'offerings'])->name('offerings');
        Route::get('at-risk-students', [ReportController::class, 'atRiskStudents'])->name('at-risk-students');
        Route::get('lecturer-workload', [ReportController::class, 'lecturerWorkload'])->name('lecturer-workload');
        Route::get('{report}/export', [ReportController::class, 'export'])->name('export');
    });

    // Manajemen pengguna (permission "manage users"; cakupan prodi diatur UserPolicy)
    Route::middleware('can:manage users')->group(function () {
        Route::get('study-programs', StudyProgramLookupController::class)->name('study-programs.index');

        Route::post('users/import', UserImportController::class.'@store')->middleware('throttle:uploads')->name('users.import');
        Route::apiResource('users', UserController::class)->names('users');
        Route::post('users/{user}/restore', [UserController::class, 'restore'])->withTrashed()->name('users.restore');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->middleware('throttle:password-reset-admin')->name('users.reset-password');
    });
});

require __DIR__.'/academic.php';
