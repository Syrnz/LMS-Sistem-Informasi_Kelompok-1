<?php

namespace App\Http\Resources;

use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Quiz */
class QuizResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $offering = $this->section?->courseOffering;
        $manage = $offering !== null && Gate::allows('manageContent', $offering);

        return [
            'id' => $this->id,
            'course_section_id' => $this->course_section_id,
            'title' => $this->title,
            'description' => $this->description,
            'open_at' => $this->open_at?->toISOString(),
            'close_at' => $this->close_at?->toISOString(),
            'duration_minutes' => $this->duration_minutes,
            'max_attempts' => $this->max_attempts,
            'shuffle_questions' => $this->shuffle_questions,
            'shuffle_options' => $this->shuffle_options,
            'result_visibility' => $this->result_visibility,
            'status' => $this->status,
            'questions_count' => $this->whenCounted('questions'),
            'questions' => $this->whenLoaded('questions', function () {
                foreach ($this->questions as $question) {
                    $question->setRelation('quiz', $this->resource);
                }

                return QuizQuestionResource::collection($this->questions)->resolve();
            }),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
        ];
    }
}
