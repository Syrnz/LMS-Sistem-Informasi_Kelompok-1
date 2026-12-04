<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\QuizQuestionRequest;
<<<<<<< HEAD
=======
use App\Http\Requests\Learning\ReorderQuizQuestionsRequest;
>>>>>>> develop
use App\Http\Resources\QuizQuestionResource;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizQuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
<<<<<<< HEAD
=======
use Illuminate\Support\Facades\Gate;
>>>>>>> develop

class QuizQuestionController extends ApiController
{
    public function __construct(private readonly QuizQuestionService $questions) {}

<<<<<<< HEAD
    public function index(Quiz $quiz, Request $request): JsonResponse
    {
        return $this->data(QuizQuestionResource::collection(
            $this->questions->list($quiz, $request->user()),
        )->resolve($request));
    }

    public function show(Quiz $quiz, QuizQuestion $question, Request $request): JsonResponse
    {
        $question = $this->questions->find($quiz, $question, $request->user());

        return $this->data((new QuizQuestionResource($question))->resolve($request));
    }

    public function store(QuizQuestionRequest $request, Quiz $quiz): JsonResponse
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $question = $this->questions->create($offering, $quiz, $request->validated(), $request->user());

        return $this->created((new QuizQuestionResource($question))->resolve($request));
    }

    public function update(QuizQuestionRequest $request, Quiz $quiz, QuizQuestion $question): JsonResponse
    {
        abort_unless($question->quiz_id === $quiz->id, 404);
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $question = $this->questions->update($offering, $quiz, $question, $request->validated(), $request->user());

        return $this->data((new QuizQuestionResource($question))->resolve($request));
    }

    public function destroy(Request $request, Quiz $quiz, QuizQuestion $question): JsonResponse
    {
        abort_unless($question->quiz_id === $quiz->id, 404);
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        $this->questions->delete($offering, $quiz, $question, $request->user());

        return $this->noContent();
    }
=======
    public function store(QuizQuestionRequest $request, Quiz $quiz): JsonResponse
    {
        Gate::authorize('manageContent', $quiz->section->courseOffering);
        $question = $this->questions->create($quiz, $request->validated(), $request->user());

        return $this->created((new QuizQuestionResource($question))->resolve());
    }

    public function update(QuizQuestionRequest $request, QuizQuestion $quiz_question): JsonResponse
    {
        Gate::authorize('manageContent', $quiz_question->quiz->section->courseOffering);
        $question = $this->questions->update($quiz_question, $request->validated(), $request->user());

        return $this->data((new QuizQuestionResource($question))->resolve());
    }

    public function destroy(Request $request, QuizQuestion $quiz_question): JsonResponse
    {
        Gate::authorize('manageContent', $quiz_question->quiz->section->courseOffering);
        $this->questions->delete($quiz_question, $request->user());

        return $this->noContent();
    }

    public function reorder(ReorderQuizQuestionsRequest $request, Quiz $quiz): JsonResponse
    {
        Gate::authorize('manageContent', $quiz->section->courseOffering);
        $this->questions->reorder($quiz, $request->validated('ordered_ids'), $request->user());

        return $this->data(['ordered_ids' => $request->validated('ordered_ids')]);
    }
>>>>>>> develop
}
