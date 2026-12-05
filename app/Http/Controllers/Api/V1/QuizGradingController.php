<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\QuizAttemptResource;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Services\Learning\QuizGradingService;
use App\Services\Learning\QuizReportService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuizGradingController extends ApiController
{
    public function __construct(
        private readonly QuizGradingService $grading,
        private readonly QuizReportService $reports,
    ) {}

    public function index(Quiz $quiz, Request $request): JsonResponse
    {
        $attempts = $this->grading->listAttemptsForGrading($quiz, $request->all(), $request->user());
        $data = $attempts->getCollection()
            ->map(fn (QuizAttempt $attempt) => (new QuizAttemptResource($attempt))->resolve($request))
            ->all();

        return $this->data($data, 200, ['pagination' => $this->paginationMeta($attempts)]);
    }

    public function showAttempt(Quiz $quiz, QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
        abort_unless($quiz_attempt->quiz_id === $quiz->id, 404);
        $quiz_attempt->load(['quiz.section.courseOffering', 'quiz.questions.options', 'answers.question', 'student.user']);
        Gate::forUser($request->user())->authorize('viewSubmissions', $quiz_attempt->quiz->section->courseOffering);

        return $this->data((new QuizAttemptResource($quiz_attempt))->resolve($request));
    }

    public function gradeAnswer(Quiz $quiz, QuizAttempt $quiz_attempt, QuizAnswer $quiz_answer, Request $request): JsonResponse
    {
        abort_unless(
            $quiz_attempt->quiz_id === $quiz->id
                && $quiz_answer->quiz_attempt_id === $quiz_attempt->id,
            404,
        );
        $validated = $request->validate([
            'score' => ['nullable', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $answer = $this->grading->gradeAnswer(
            $quiz_answer,
            $validated['score'] ?? null,
            $validated['feedback'] ?? null,
            $request->user()
        );

        return $this->data($answer);
    }

    public function gradeMany(Quiz $quiz, QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
        abort_unless($quiz_attempt->quiz_id === $quiz->id, 404);
        $validated = $request->validate([
            'grades' => ['required', 'array', 'max:200'],
            'grades.*.quiz_answer_id' => ['required', 'uuid'],
            'grades.*.score' => ['nullable', 'numeric', 'min:0'],
            'grades.*.feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $attempt = $this->grading->gradeMany($quiz_attempt, $validated['grades'], $request->user());

        return $this->data(new QuizAttemptResource($attempt));
    }

    public function report(Quiz $quiz, Request $request): JsonResponse
    {
        $report = $this->reports->forQuiz($quiz, $request->all(), $request->user());

        return $this->data($report['rows']->items(), 200, [
            'summary' => $report['summary'],
            'question_stats' => $report['question_stats'],
            'pagination' => $this->paginationMeta($report['rows']),
        ]);
    }

    public function exportReport(Quiz $quiz, Request $request): StreamedResponse
    {
        $csv = $this->reports->csvForQuiz($quiz, $request->user());

        return response()->streamDownload(
            fn () => print ($csv['content']),
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function offeringReport(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $report = $this->reports->forOffering($course_offering, $request->all(), $request->user());

        return $this->data($report['rows']->items(), 200, [
            'quizzes' => $report['quizzes'],
            'quiz_averages' => $report['quiz_averages'],
            'pagination' => $this->paginationMeta($report['rows']),
        ]);
    }

    public function exportOfferingReport(CourseOffering $course_offering, Request $request): StreamedResponse
    {
        $csv = $this->reports->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            fn () => print ($csv['content']),
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    private function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
