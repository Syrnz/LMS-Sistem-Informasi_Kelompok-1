<?php

namespace App\Http\Resources;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Course */
class CourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'study_program_id' => $this->study_program_id,
            'study_program' => $this->whenLoaded('studyProgram', fn () => [
                'code' => $this->studyProgram->code,
                'name' => $this->studyProgram->name,
            ]),
            'code' => $this->code,
            'name' => $this->name,
            'credits' => $this->credits,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'offerings_count' => $this->whenCounted('offerings'),
        ];
    }
}
