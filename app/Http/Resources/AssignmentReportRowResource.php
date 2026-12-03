<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class AssignmentReportRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'student_id' => $this['student_id'],
            'nim' => $this['nim'],
            'full_name' => $this['full_name'],
            'enrollment_status' => $this['enrollment_status'],
            'cells' => (object) $this['cells'],
            'average_score' => $this['average_score'],
            'graded_count' => $this['graded_count'],
            'late_count' => $this['late_count'],
            'missing_count' => $this['missing_count'],
        ];
    }
}
