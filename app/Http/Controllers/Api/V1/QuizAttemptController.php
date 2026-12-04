<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\QuizAnswerRequest;
use App\Http\Resources\QuizAttemptResource;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizAttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizAttemptController extends ApiController
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

    public function start(Quiz $quiz, Request $request): JsonResponse
    {
        $attempt = $this->attempts->startOrResume($quiz, $request->user());
        $payload = (new QuizAttemptResource($attempt))->resolve($request);

        return $attempt->wasRecentlyCreated
            ? $this->created($payload)
            : $this->data($payload);
    }

    public function show(QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
        $attempt = $this->attempts->getForStudent($quiz_attempt, $request->user());

        return $this->data((new QuizAttemptResource($attempt))->resolve($request));
    }

    public function saveAnswer(
        QuizAnswerRequest $request,
        QuizAttempt $quiz_attempt,
        QuizQuestion $quiz_question,
    ): JsonResponse {
        $answer = $this->attempts->saveAnswer(
            $quiz_attempt,
            $quiz_question,
            $request->validated(),
            $request->user(),
        );

        return $this->data([
            'id' => $answer->id,
            'quiz_attempt_id' => $answer->quiz_attempt_id,
            'quiz_question_id' => $answer->quiz_question_id,
            'quiz_option_id' => $answer->quiz_option_id,
            'answer_text' => $answer->answer_text,
        ]);
    }

    public function submit(QuizAttempt $quiz_attempt, Request $request): JsonResponse
    {
        $attempt = $this->attempts->submit($quiz_attempt, $request->user());

        return $this->data((new QuizAttemptResource($attempt))->resolve($request));
    }
}
