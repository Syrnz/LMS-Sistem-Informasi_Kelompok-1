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
<<<<<<< HEAD
=======
use Illuminate\Support\Facades\Gate;
>>>>>>> develop

class QuizController extends ApiController
{
    public function __construct(private readonly QuizService $quizzes) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
<<<<<<< HEAD
        return $this->data(QuizResource::collection(
            $this->quizzes->listForOffering($course_offering, $request->user()),
        )->resolve($request));
=======
        Gate::authorize('viewContent', $course_offering);
        $quizzes = $this->quizzes->list($course_offering, $request->user())->loadCount('questions');

        return $this->data(QuizResource::collection(
            $quizzes,
        )->resolve());
>>>>>>> develop
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): JsonResponse
    {
<<<<<<< HEAD
        $quiz = $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return $this->created((new QuizResource($quiz))->resolve($request));
=======
        Gate::authorize('manageContent', $course_offering);
        $quiz = $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return $this->created((new QuizResource($quiz))->resolve());
>>>>>>> develop
    }

    public function show(Quiz $quiz, Request $request): JsonResponse
    {
<<<<<<< HEAD
        $quiz = $this->quizzes->findForViewer($quiz, $request->user());

        return $this->data((new QuizResource($quiz))->resolve($request));
=======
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
>>>>>>> develop
    }

    public function update(QuizRequest $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $quiz = $this->quizzes->update($offering, $quiz, $request->validated(), $request->user());

<<<<<<< HEAD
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
=======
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
>>>>>>> develop
    }
}
