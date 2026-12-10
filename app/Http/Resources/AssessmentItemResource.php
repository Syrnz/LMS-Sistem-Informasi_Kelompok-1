<?php

namespace App\Http\Resources;

use App\Models\AssessmentItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AssessmentItem */
class AssessmentItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sourceType = $this->assignment_id !== null ? 'assignment' : ($this->quiz_id !== null ? 'quiz' : 'manual');
        $sourceTitle = match ($sourceType) {
            'assignment' => $this->relationLoaded('assignment') ? $this->assignment?->title : null,
            'quiz' => $this->relationLoaded('quiz') ? $this->quiz?->title : null,
            default => null,
        };

        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'name' => $this->name,
            'category' => $this->category,
            'weight' => (float) $this->weight,
            'max_score' => (float) $this->max_score,
            'source' => [
                'type' => $sourceType,
                'assignment_id' => $this->assignment_id,
                'quiz_id' => $this->quiz_id,
                'title' => $sourceTitle,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
