<?php

namespace App\Http\Resources;

use App\Models\AssignmentSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssignmentSubmission */
class AssignmentSubmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isStudent = $request->user()?->hasRole('mahasiswa') ?? false;
        $canViewGrade = ! $isStudent || $this->status === 'graded';

        return [
            'id' => $this->id,
            'status' => $this->status,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'score' => $this->when($canViewGrade, $this->score),
            'feedback' => $this->when($canViewGrade, $this->feedback),
            'graded_at' => $this->when($canViewGrade, $this->graded_at?->toISOString()),
            'graded_by' => $this->when(! $isStudent && $canViewGrade, $this->graded_by),
            'needs_regrade' => $this->when(
                ! $isStudent,
                $this->status === 'submitted' && $this->graded_at !== null,
            ),
            'enrollment_status' => $this->when(isset($this->enrollment_status), $this->enrollment_status),
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'nim' => $this->student->nim,
                'full_name' => $this->student->full_name,
            ]),
            'attempts' => SubmissionAttemptResource::collection($this->whenLoaded('attempts')),
        ];
    }
}
