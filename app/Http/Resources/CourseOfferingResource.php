<?php

namespace App\Http\Resources;

use App\Models\CourseOffering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CourseOffering */
class CourseOfferingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'course' => $this->whenLoaded('course', fn () => [
                'code' => $this->course->code,
                'name' => $this->course->name,
                'study_program_id' => $this->course->study_program_id,
            ]),
            'semester_id' => $this->semester_id,
            'semester' => $this->whenLoaded('semester', fn () => [
                'name' => $this->semester->name,
                'academic_year' => $this->semester->academicYear?->name,
            ]),
            'class_code' => $this->class_code,
            'capacity' => $this->capacity,
            'delivery_mode' => $this->delivery_mode,
            'status' => $this->status,
            'lecturers' => OfferingLecturerResource::collection($this->whenLoaded('offeringLecturers')),
            'schedules' => OfferingScheduleResource::collection($this->whenLoaded('schedules')),
            'enrollments_count' => $this->whenCounted('enrollments'),
            'enrollments' => EnrollmentResource::collection($this->whenLoaded('enrollments')),
        ];
    }
}
