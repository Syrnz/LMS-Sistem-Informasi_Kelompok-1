<?php

namespace App\Http\Resources;

use App\Models\QuizQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
<<<<<<< HEAD
=======
use Illuminate\Support\Facades\Gate;
>>>>>>> develop

/** @mixin QuizQuestion */
class QuizQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
<<<<<<< HEAD
=======
        $quiz = $this->relationLoaded('quiz') ? $this->quiz : $this->quiz()->with('section.courseOffering')->first();
        $manage = $quiz?->section?->courseOffering !== null
            && Gate::allows('manageContent', $quiz->section->courseOffering);

>>>>>>> develop
        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'question_text' => $this->question_text,
            'question_type' => $this->question_type,
            'points' => (float) $this->points,
            'position' => $this->position,
            'image' => $this->whenLoaded('mediaFile', fn () => $this->mediaFile
<<<<<<< HEAD
                ? (new MediaFileResource($this->mediaFile))->resolve($request)
                : null),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->option_text,
                'is_correct' => $option->is_correct,
                'position' => $option->position,
            ])->values()),
=======
                ? (new MediaFileResource($this->mediaFile))->resolve()
                : null),
            'options' => $this->whenLoaded('options', fn () => $this->options->map(function ($option) use ($manage) {
                $value = [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                    'position' => $option->position,
                ];
                if ($manage) {
                    $value['is_correct'] = $option->is_correct;
                }

                return $value;
            })),
>>>>>>> develop
        ];
    }
}
