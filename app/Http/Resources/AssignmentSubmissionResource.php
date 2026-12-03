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
        return [
            'id' => $this->id,
            'status' => $this->status,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'attempts' => SubmissionAttemptResource::collection($this->whenLoaded('attempts')),
        ];
    }
}
