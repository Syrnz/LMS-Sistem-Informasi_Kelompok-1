<?php

namespace App\Http\Resources;

use App\Models\StudyProgram;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudyProgram */
class StudyProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'degree_level' => $this->degree_level,
            'faculty_name' => $this->faculty_name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'students_count' => $this->whenCounted('students'),
            'lecturers_count' => $this->whenCounted('lecturers'),
        ];
    }
}
