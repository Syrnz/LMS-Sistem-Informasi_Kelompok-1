<?php

namespace App\Http\Resources;

use App\Models\OfferingLecturer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OfferingLecturer */
class OfferingLecturerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_offering_id' => $this->course_offering_id,
            'lecturer_id' => $this->lecturer_id,
            'lecturer' => $this->whenLoaded('lecturer', fn () => [
                'nidn' => $this->lecturer->nidn,
                'full_name' => $this->lecturer->full_name,
            ]),
            'teaching_role' => $this->teaching_role,
        ];
    }
}
