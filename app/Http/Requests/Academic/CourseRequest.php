<?php

namespace App\Http\Requests\Academic;

use App\Models\Course;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseRequest extends FormRequest
{
    public function authorize(AcademicScopeService $scope): bool
    {
        if (! $this->user()?->can('manage academic data')) {
            return false;
        }

        $course = $this->route('course');

        if ($course instanceof Course) {
            $scope->assertCourseAccess($this->user(), $course);
        }

        return true;
    }

    public function rules(AcademicScopeService $scope): array
    {
        $course = $this->route('course');
        $required = $course ? ['sometimes', 'required'] : ['required'];
        $studyProgramId = $this->input('study_program_id', $course?->study_program_id);
        $programRule = Rule::exists('study_programs', 'id');

        if (! $this->user()->hasRole('super_admin')) {
            $programRule->whereIn('id', $scope->studyProgramIds($this->user()));
        }

        return [
            'study_program_id' => [...$required, 'uuid', $programRule],
            'code' => [
                ...$required,
                'string',
                'max:30',
                Rule::unique('courses', 'code')
                    ->where('study_program_id', $studyProgramId)
                    ->ignore($course?->id),
            ],
            'name' => [...$required, 'string', 'max:150'],
            'credits' => [...$required, 'integer', 'between:1,32767'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
