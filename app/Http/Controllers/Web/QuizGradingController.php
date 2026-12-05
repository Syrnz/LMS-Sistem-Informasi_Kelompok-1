<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Learning\QuizGradingService;
use App\Services\Learning\QuizReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuizGradingController extends Controller
{
    public function __construct(
        private readonly QuizGradingService $grading,
        private readonly QuizReportService $reports,
    ) {}

    public function index(CourseOffering $course_offering, Quiz $quiz, Request $request): View
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $attempts = $this->grading->listAttemptsForGrading($quiz, $request->all(), $request->user());

        return view('quizzes.grading.index', [
            'title' => 'Penilaian Kuis: '.$quiz->title,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $quiz,
            'attempts' => $attempts,
        ]);
    }

    public function showAttempt(CourseOffering $course_offering, Quiz $quiz, QuizAttempt $quiz_attempt, Request $request): View
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        abort_unless($quiz_attempt->quiz_id === $quiz->id, 404);
        Gate::forUser($request->user())->authorize('viewSubmissions', $course_offering);
        $quiz_attempt->load(['student.user', 'quiz.questions.options', 'answers.question', 'answers.grader']);

        return view('quizzes.grading.show', [
            'title' => 'Nilai Esai: '.$quiz_attempt->student->full_name,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $quiz,
            'attempt' => $quiz_attempt,
        ]);
    }

    public function gradeAnswer(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $quiz_attempt,
        QuizAnswer $quiz_answer,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        abort_unless($quiz_attempt->quiz_id === $quiz->id, 404);
        abort_unless($quiz_answer->quiz_attempt_id === $quiz_attempt->id, 404);

        $validated = $request->validate([
            'score' => ['nullable', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->grading->gradeAnswer(
            $quiz_answer,
            $validated['score'] ?? null,
            $validated['feedback'] ?? null,
            $request->user(),
        );

        return back()->with('status', 'Nilai jawaban berhasil disimpan.');
    }

    public function gradeMany(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $quiz_attempt,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        abort_unless($quiz_attempt->quiz_id === $quiz->id, 404);

        $validated = $request->validate([
            'grades' => ['required', 'array', 'max:200'],
            'grades.*.quiz_answer_id' => ['required', 'uuid'],
            'grades.*.score' => ['nullable', 'numeric', 'min:0'],
            'grades.*.feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->grading->gradeMany($quiz_attempt, $validated['grades'], $request->user());

        return back()->with('status', 'Semua nilai esai berhasil disimpan secara massal.');
    }

    public function report(CourseOffering $course_offering, Quiz $quiz, Request $request): View
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $report = $this->reports->forQuiz($quiz, $filters, $request->user());

        return view('quizzes.grading.report', [
            'title' => 'Rekap Kuis: '.$quiz->title,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $quiz,
            'filters' => $filters,
            ...$report,
        ]);
    }

    public function downloadCsv(CourseOffering $course_offering, Quiz $quiz, Request $request): StreamedResponse
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $csv = $this->reports->csvForQuiz($quiz, $request->user());

        return response()->streamDownload(
            fn () => print ($csv['content']),
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function offeringReport(CourseOffering $course_offering, Request $request): View
    {
        $this->assertBelongsToOffering($course_offering, null);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $report = $this->reports->forOffering($course_offering, $filters, $request->user());

        return view('quizzes.grading.offering-report', [
            'title' => 'Rekap Kuis Kelas',
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quizzes' => $report['quizzes'],
            'rows' => $report['rows'],
            'quizAverages' => $report['quiz_averages'],
            'filters' => $filters,
        ]);
    }

    public function offeringDownloadCsv(CourseOffering $course_offering, Request $request): StreamedResponse
    {
        $this->assertBelongsToOffering($course_offering, null);
        $csv = $this->reports->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            fn () => print ($csv['content']),
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    private function assertBelongsToOffering(CourseOffering $offering, ?Quiz $quiz): void
    {
        if ($quiz !== null) {
            abort_unless($quiz->section?->course_offering_id === $offering->id, 404);
        }
    }
}
