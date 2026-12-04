<?php

namespace App\Http\Resources;

use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quiz */
class QuizResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_section_id' => $this->course_section_id,
            'section' => $this->whenLoaded('section', fn () => [
                'id' => $this->section->id,
                'title' => $this->section->title,
                'is_published' => $this->section->is_published,
            ]),
            'title' => $this->title,
            'description' => $this->description,
            'duration_minutes' => $this->duration_minutes,
            'open_at' => $this->open_at?->toISOString(),
            'close_at' => $this->close_at?->toISOString(),
            'max_attempts' => $this->max_attempts,
            'shuffle_questions' => $this->shuffle_questions,
            'shuffle_options' => $this->shuffle_options,
            'result_visibility' => $this->result_visibility,
            'status' => $this->status,
            'question_count' => $this->whenCounted('questions'),
            'student_attempts_count' => $this->when(isset($this->student_attempts_count), (int) $this->student_attempts_count),
            'latest_attempt_status' => $this->when(isset($this->latest_attempt_status), $this->latest_attempt_status),
        ];
    }
}
