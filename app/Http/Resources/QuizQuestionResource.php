<?php

namespace App\Http\Resources;

use App\Models\QuizQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin QuizQuestion */
class QuizQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'question_text' => $this->question_text,
            'question_type' => $this->question_type,
            'points' => (float) $this->points,
            'position' => $this->position,
            'image' => $this->whenLoaded('mediaFile', fn () => $this->mediaFile
                ? (new MediaFileResource($this->mediaFile))->resolve($request)
                : null),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->option_text,
                'is_correct' => $option->is_correct,
                'position' => $option->position,
            ])->values()),
        ];
    }
}
