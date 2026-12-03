<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuizAttemptResource;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Learning\QuizAttemptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuizAttemptController extends Controller
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

    public function info(Request $request, CourseOffering $course_offering, Quiz $quiz): View
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $info = $this->attempts->infoForStudent($quiz, $request->user());

        return view('quizzes.student-info', [
            'title' => 'Informasi Kuis',
            'offering' => $course_offering->load('course'),
            ...$info,
        ]);
    }

    public function start(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $attempt = $this->attempts->startOrResume($quiz, $request->user());

        return redirect()->route('my-classes.quizzes.attempts.show', [$course_offering, $quiz, $attempt]);
    }

    public function show(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $quiz_attempt,
    ): View {
        abort_unless(
            $quiz->section?->course_offering_id === $course_offering->id
                && $quiz_attempt->quiz_id === $quiz->id,
            404,
        );
        $attempt = $this->attempts->getForStudent($quiz_attempt, $request->user());
        $attemptData = (new QuizAttemptResource($attempt))->resolve($request);

        return view('quizzes.take', [
            'title' => 'Mengerjakan Kuis',
            'offering' => $course_offering->load('course'),
            'attemptData' => $attemptData,
            'answersUrl' => route('api.v1.quiz-attempts.answers.update', $attempt),
            'submitUrl' => route('api.v1.quiz-attempts.submit', $attempt),
        ]);
    }
}
