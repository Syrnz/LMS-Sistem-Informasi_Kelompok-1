<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\QuizRequest;
use App\Http\Resources\QuizResource;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Services\Learning\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class QuizController extends ApiController
{
    public function __construct(private readonly QuizService $quizzes) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        Gate::authorize('viewContent', $course_offering);
        $quizzes = $this->quizzes->list($course_offering, $request->user())->loadCount('questions');

        return $this->data(QuizResource::collection(
            $quizzes,
        )->resolve());
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): JsonResponse
    {
        Gate::authorize('manageContent', $course_offering);
        $quiz = $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return $this->created((new QuizResource($quiz))->resolve());
    }

    public function show(Quiz $quiz, Request $request): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::authorize('viewContent', $offering);
        abort_if(
            $quiz->status === 'draft'
                && ! $request->user()->can('viewDraftContent', $offering),
            404,
        );
        $quiz = $this->quizzes->find($offering, $quiz);

        return $this->data((new QuizResource($quiz))->resolve());
    }

    public function update(QuizRequest $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $quiz = $this->quizzes->update($offering, $quiz, $request->validated(), $request->user());

        return $this->data((new QuizResource($quiz))->resolve());
    }

    public function destroy(Request $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::authorize('manageContent', $offering);
        $this->quizzes->delete($quiz, $request->user());

        return $this->noContent();
    }

    public function publish(Request $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::authorize('manageContent', $offering);

        return $this->data((new QuizResource($this->quizzes->publish($quiz, $request->user())))->resolve());
    }

    public function close(Request $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::authorize('manageContent', $offering);

        return $this->data((new QuizResource($this->quizzes->close($quiz, $request->user())))->resolve());
    }
}
