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

class QuizController extends ApiController
{
    public function __construct(private readonly QuizService $quizzes) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        return $this->data(QuizResource::collection(
            $this->quizzes->listForOffering($course_offering, $request->user()),
        )->resolve($request));
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $quiz = $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return $this->created((new QuizResource($quiz))->resolve($request));
    }

    public function show(Quiz $quiz, Request $request): JsonResponse
    {
        $quiz = $this->quizzes->findForViewer($quiz, $request->user());

        return $this->data((new QuizResource($quiz))->resolve($request));
    }

    public function update(QuizRequest $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $quiz = $this->quizzes->update($offering, $quiz, $request->validated(), $request->user());

        return $this->data((new QuizResource($quiz))->resolve($request));
    }

    public function destroy(Quiz $quiz, Request $request): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $result = $this->quizzes->delete($offering, $quiz, $request->user());

        return $result === null
            ? $this->noContent()
            : $this->data((new QuizResource($result))->resolve($request));
    }

    public function publish(Quiz $quiz, Request $request): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $quiz = $this->quizzes->publish($offering, $quiz, $request->user());

        return $this->data((new QuizResource($quiz))->resolve($request));
    }

    public function close(Quiz $quiz, Request $request): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $quiz = $this->quizzes->close($offering, $quiz, $request->user());

        return $this->data((new QuizResource($quiz))->resolve($request));
    }
}
