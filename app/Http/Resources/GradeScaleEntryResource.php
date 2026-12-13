<?php

namespace App\Http\Resources;

use App\Models\GradeScaleEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GradeScaleEntry */
class GradeScaleEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'letter' => $this->letter,
            'min_score' => (float) $this->min_score,
            'grade_point' => (float) $this->grade_point,
        ];
    }
}
