<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class AttendanceReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'student_id' => $this['student_id'],
            'nim' => $this['nim'],
            'full_name' => $this['full_name'],
            'enrollment_status' => $this['enrollment_status'],
            'counts' => $this['counts'],
            'percentage' => $this['percentage'],
            'below_minimum' => $this['below_minimum'],
        ];
    }
}
