<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseOfferingRequest extends FormRequest
{
    public function authorize(AcademicScopeService $scope): bool
    {
        if (! $this->user()?->can('manage academic data')) {
            return false;
        }

        $offering = $this->route('course_offering');

        if ($offering instanceof CourseOffering) {
            $scope->assertOfferingAccess($this->user(), $offering);
        }

        return true;
    }

    public function rules(AcademicScopeService $scope): array
    {
        $offering = $this->route('course_offering');
        $required = $offering ? ['sometimes', 'required'] : ['required'];
        $courseId = $this->input('course_id', $offering?->course_id);
        $semesterId = $this->input('semester_id', $offering?->semester_id);
        $courseRule = Rule::exists('courses', 'id');

        if (! $this->user()->hasRole('super_admin')) {
            $courseRule->whereIn('study_program_id', $scope->studyProgramIds($this->user()));
        }

        return [
            'course_id' => [...$required, 'uuid', $courseRule],
            'semester_id' => [...$required, 'uuid', Rule::exists('semesters', 'id')],
            'class_code' => [
                ...$required,
                'string',
                'max:20',
                Rule::unique('course_offerings', 'class_code')
                    ->where(fn ($query) => $query->where('course_id', $courseId)->where('semester_id', $semesterId))
                    ->ignore($offering?->id),
            ],
            'capacity' => [...$required, 'integer', 'min:1'],
            'delivery_mode' => ['sometimes', 'required', Rule::in(['offline', 'online', 'hybrid'])],
            'status' => ['sometimes', 'required', Rule::in(['draft', 'active', 'completed', 'cancelled'])],
        ];
    }
}
