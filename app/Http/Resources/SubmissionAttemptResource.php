<?php

namespace App\Http\Resources;

use App\Models\SubmissionAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubmissionAttempt */
class SubmissionAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attempt_number' => $this->attempt_number,
            'text' => $this->submission_text,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'is_late' => $this->is_late,
            'attachments' => $this->whenLoaded('attachments', fn () => MediaFileResource::collection(
                $this->attachments->pluck('mediaFile')->filter()->values(),
            )),
        ];
    }
}
