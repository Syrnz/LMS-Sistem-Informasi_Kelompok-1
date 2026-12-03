<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\QuizQuestionRequest;
use App\Http\Requests\Learning\ReorderQuizQuestionsRequest;
use App\Http\Resources\QuizQuestionResource;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizQuestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class QuizQuestionController extends ApiController
{
    public function __construct(private readonly QuizQuestionService $questions) {}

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
}
