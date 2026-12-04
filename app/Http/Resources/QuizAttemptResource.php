<?php

namespace App\Http\Resources;

use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuizAttempt */
class QuizAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canReview = $this->canReview();
        $scoreVisible = $this->scoreVisible();
        $answers = $this->answers->keyBy('quiz_question_id');
        $questions = $this->quiz->questions;

        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'attempt_number' => $this->attempt_number,
            'status' => $this->status,
            'started_at' => $this->started_at?->toIso8601String(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'deadline_at' => $this->deadline()->toIso8601String(),
            'score' => $scoreVisible ? (float) $this->score : null,
            'score_visible' => $scoreVisible,
            'results_visible' => $canReview,
            'questions' => $questions->map(function (QuizQuestion $question) use ($answers, $canReview) {
                $answer = $answers->get($question->id);

                return [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'points' => (float) $question->points,
                    'position' => $question->position,
                    'image' => $question->mediaFile
                        ? (new MediaFileResource($question->mediaFile))->resolve(request())
                        : null,
                    'options' => $question->options->map(fn ($option) => array_filter([
                        'id' => $option->id,
                        'text' => $option->option_text,
                        'position' => $option->position,
                        'is_correct' => $canReview ? (bool) $option->is_correct : null,
                    ], fn ($value) => $value !== null))->values(),
                    'answer' => $answer ? array_filter([
                        'id' => $answer->id,
                        'quiz_option_id' => $answer->quiz_option_id,
                        'answer_text' => $answer->answer_text,
                        'is_correct' => $canReview ? $answer->is_correct : null,
                        'score' => $canReview ? ($answer->score === null ? null : (float) $answer->score) : null,
                        'feedback' => $canReview ? $answer->feedback : null,
                    ], fn ($value) => $value !== null) : null,
                ];
            })->values(),
        ];
    }
}
