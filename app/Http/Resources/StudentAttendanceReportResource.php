<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class StudentAttendanceReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'percentage' => $this['percentage'],
            'completed_sessions' => $this['completed_sessions'],
            'minimum_percentage' => $this['minimum_percentage'],
            'below_minimum' => $this['below_minimum'],
            'counts' => $this['counts'],
            'sessions' => $this['sessions'],
        ];
    }
}
