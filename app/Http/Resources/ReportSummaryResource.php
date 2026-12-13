<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class ReportSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'semester' => $this['semester'],
            'active_offerings' => $this['active_offerings'],
            'reported_offerings' => $this['reported_offerings'],
            'unique_students' => $this['unique_students'],
            'lecturers' => $this['lecturers'],
            'average_attendance' => $this['average_attendance'],
            'published_offering_percentage' => $this['published_offering_percentage'],
            'average_final_score' => $this['average_final_score'],
            'letter_distribution' => $this['letter_distribution'],
        ];
    }
}
