<?php

namespace App\Http\Resources;

use App\Models\Assignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Assignment */
class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_section_id' => $this->course_section_id,
            'section' => $this->whenLoaded('section', function () {
                $section = $this->section;
                $offering = $section->relationLoaded('courseOffering') ? $section->courseOffering : null;

                return [
                    'id' => $section->id,
                    'title' => $section->title,
                    'course_offering_id' => $section->course_offering_id,
                    'course_offering' => $offering === null ? null : [
                        'id' => $offering->id,
                        'class_code' => $offering->class_code,
                        'status' => $offering->status,
                        'course' => $offering->relationLoaded('course') ? [
                            'code' => $offering->course->code,
                            'name' => $offering->course->name,
                        ] : null,
                    ],
                ];
            }),
            'title' => $this->title,
            'description' => $this->description,
            'submission_type' => $this->submission_type,
            'max_score' => (float) $this->max_score,
            'max_attempts' => $this->max_attempts,
            'open_at' => $this->open_at?->toISOString(),
            'due_at' => $this->due_at?->toISOString(),
            'close_at' => $this->close_at?->toISOString(),
            'allow_late_submission' => $this->allow_late_submission,
            'status' => $this->status,
            'attachments' => $this->whenLoaded('attachments', fn () => MediaFileResource::collection(
                $this->attachments->pluck('mediaFile')->filter()->values(),
            )),
            'counts' => $this->when(
                isset($this->submitted_count) || isset($this->pending_grading_count),
                fn () => [
                    'enrolled' => $this->enrolled_count,
                    'submitted' => (int) ($this->submitted_count ?? 0),
                    'pending_grading' => (int) ($this->pending_grading_count ?? 0),
                ],
            ),
            'student_status' => $this->when(
                isset($this->student_status),
                fn () => [
                    'status' => $this->student_status,
                    'attempt_number' => $this->latest_attempt_number,
                    'submitted_at' => $this->latest_submitted_at?->toISOString(),
                    'is_late' => (bool) $this->latest_attempt_is_late,
                ],
            ),
        ];
    }
}
