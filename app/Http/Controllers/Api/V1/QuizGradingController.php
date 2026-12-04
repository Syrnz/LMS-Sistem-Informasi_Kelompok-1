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

        return QuizAttemptResource::collection($attempts)->response();
    }

    public function showAttempt(QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
        $quiz_attempt->load(['quiz.section.courseOffering', 'quiz.questions.options', 'answers.question', 'student.user']);
        Gate::forUser($request->user())->authorize('manageGrading', $quiz_attempt->quiz->section->courseOffering);

        return $this->data(new QuizAttemptResource($quiz_attempt));
    }

    public function gradeAnswer(QuizAnswer $quiz_answer, Request $request): JsonResponse
    {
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

    public function gradeMany(QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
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

        return response()->json([
            'data' => $report['rows'],
            'meta' => [
                'summary' => $report['summary'],
                'question_stats' => $report['question_stats'],
            ],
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

        return response()->json([
            'data' => $report['rows'],
            'meta' => [
                'quizzes' => $report['quizzes'],
                'quiz_averages' => $report['quiz_averages'],
            ],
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
}
