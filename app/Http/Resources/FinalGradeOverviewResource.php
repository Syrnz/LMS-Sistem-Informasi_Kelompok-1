<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinalGradeOverviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->resource['status'],
            'published_at' => $this->resource['published_at'],
            'published_by' => $this->resource['published_by'],
            'student_count' => $this->resource['student_count'],
            'row_count' => $this->resource['row_count'],
            'can_publish' => $this->resource['can_publish'],
            'cannot_publish_reasons' => $this->resource['cannot_publish_reasons'],
            'pending' => $this->resource['pending'],
            'differences' => $this->resource['differences'],
        ];
    }
}
