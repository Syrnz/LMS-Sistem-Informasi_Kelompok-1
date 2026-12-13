<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
class ReportLecturerWorkloadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'full_name' => $this['full_name'],
            'nidn' => $this['nidn'],
            'offerings' => $this['offerings'],
            'students' => $this['students'],
            'pending_assessments' => $this['pending_assessments'],
            'unpublished_offerings' => $this['unpublished_offerings'],
        ];
    }
}
