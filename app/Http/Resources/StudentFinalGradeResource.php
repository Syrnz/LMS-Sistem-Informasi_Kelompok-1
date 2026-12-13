<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentFinalGradeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'published' => $this->resource['published'],
            'offering' => $this->resource['offering'],
            'final' => $this->resource['final'],
            'components' => $this->resource['components'],
        ];
    }
}
