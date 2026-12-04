<?php

namespace App\Http\Resources;

use App\Models\QuizAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuizAttempt */
class QuizAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $now = CarbonImmutable::now('UTC');
        $quiz = $this->quiz;
        $deadline = $this->started_at->utc()->addMinutes($quiz->duration_minutes);
        if ($quiz->close_at !== null && $quiz->close_at->lessThan($deadline)) {
            $deadline = $quiz->close_at->utc();
        }

        $answers = $this->answers->keyBy('quiz_question_id');
        $containsEssay = $quiz->questions->contains('question_type', 'essay');

        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'attempt_number' => $this->attempt_number,
            'status' => $this->status,
            'started_at' => $this->started_at?->toISOString(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'deadline' => $deadline->toISOString(),
            'server_now' => $now->toISOString(),
            'score' => $this->score === null ? null : (float) $this->score,
            'score_status' => $this->score === null && $containsEssay
                ? 'menunggu_penilaian'
                : ($this->status === 'in_progress' ? 'belum_dikirim' : 'selesai'),
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'questions' => $quiz->questions->map(function ($question) use ($answers, $request) {
                    $answer = $answers->get($question->id);

                    return [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'points' => (float) $question->points,
                        'position' => $question->position,
                        'image' => $question->mediaFile === null
                            ? null
                            : (new MediaFileResource($question->mediaFile))->resolve($request),
                        'options' => $question->options->map(fn ($option) => [
                            'id' => $option->id,
                            'option_text' => $option->option_text,
                        ])->values(),
                        'answer' => [
                            'quiz_option_id' => $answer?->quiz_option_id,
                            'answer_text' => $answer?->answer_text,
                        ],
                    ];
                })->values(),
            ],
        ];
    }
}
