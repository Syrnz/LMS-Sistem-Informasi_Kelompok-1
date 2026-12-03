<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Enrollment */
class EnrollmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn () => [
                'nim' => $this->student->nim,
                'full_name' => $this->student->full_name,
            ]),
            'enrolled_at' => $this->enrolled_at?->toIso8601String(),
            'status' => $this->status,
        ];
    }
}
