<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class ReportOfferingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'offering_id' => $this['offering_id'],
            'course_code' => $this['course_code'],
            'course_name' => $this['course_name'],
            'class_code' => $this['class_code'],
            'offering_status' => $this['offering_status'],
            'coordinator_name' => $this['coordinator_name'],
            'participants' => $this['participants'],
            'average_attendance' => $this['average_attendance'],
            'assignments_submitted' => $this['assignments_submitted'],
            'assignments_graded' => $this['assignments_graded'],
            'assignments_graded_percentage' => $this['assignments_graded_percentage'],
            'pending_assessments' => $this['pending_assessments'],
            'final_grade_status' => $this['final_grade_status'],
            'final_grade_published_at' => $this['final_grade_published_at'],
            'average_final_score' => $this['average_final_score'],
            'is_problematic' => $this['is_problematic'],
            'problem_reasons' => $this['problem_reasons'],
        ];
    }
}
