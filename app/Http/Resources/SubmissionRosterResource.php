<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class SubmissionRosterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'assignment_submission_id' => $this['assignment_submission_id'],
            'student' => [
                'id' => $this['student_id'],
                'nim' => $this['nim'],
                'full_name' => $this['full_name'],
            ],
            'enrollment_status' => $this['enrollment_status'],
            'status' => $this['status'],
            'needs_regrade' => $this['needs_regrade'],
            'score' => $this['score'],
            'feedback' => $this['feedback'],
            'attempt_count' => $this['attempt_count'],
            'latest_attempt' => $this['latest_attempt'] === null
                ? null
                : (new SubmissionAttemptResource($this['latest_attempt']))->resolve($request),
        ];
    }
}
