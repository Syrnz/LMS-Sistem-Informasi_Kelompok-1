<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentFinalGradeListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'has_grades' => $this->resource['has_grades'],
            'semesters' => $this->resource['semesters'],
            'cumulative' => $this->resource['cumulative'],
        ];
    }
}
