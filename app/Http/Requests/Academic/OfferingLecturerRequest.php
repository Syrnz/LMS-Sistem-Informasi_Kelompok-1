<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Models\OfferingLecturer;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OfferingLecturerRequest extends FormRequest
{
    public function authorize(AcademicScopeService $scope): bool
    {
        if (! $this->user()?->can('manage academic data')) {
            return false;
        }

        $offering = $this->route('course_offering');

        if (! $offering instanceof CourseOffering) {
            return false;
        }

        $scope->assertOfferingAccess($this->user(), $offering);

        $assignment = $this->route('offering_lecturer');

        return ! $assignment instanceof OfferingLecturer
            || $offering->offeringLecturers()->whereKey($assignment->id)->exists();
    }

    public function rules(AcademicScopeService $scope): array
    {
        $assignment = $this->route('offering_lecturer');
        $lecturerRule = Rule::exists('lecturers', 'id')->where('status', 'active');

        if (! $this->user()->hasRole('super_admin')) {
            $lecturerRule->whereIn('study_program_id', $scope->studyProgramIds($this->user()));
        }

        return [
            'lecturer_id' => $assignment ? ['prohibited'] : ['required', 'uuid', $lecturerRule],
            'teaching_role' => ['required', Rule::in(['coordinator', 'lecturer', 'assistant'])],
        ];
    }
}
