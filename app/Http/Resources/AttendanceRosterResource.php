<?php

namespace App\Http\Resources;

use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Enrollment */
class AttendanceRosterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $attendance = $this->student->attendances->first();

        return [
            'student_id' => $this->student_id,
            'nim' => $this->student->nim,
            'full_name' => $this->student->full_name,
            'attendance' => $attendance ? [
                'id' => $attendance->id,
                'status' => $attendance->status,
                'note' => $attendance->notes,
                'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            ] : null,
        ];
    }
}
