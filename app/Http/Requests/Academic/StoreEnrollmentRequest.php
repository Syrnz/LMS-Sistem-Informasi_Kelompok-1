<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;

class StoreEnrollmentRequest extends FormRequest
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

        return true;
    }

    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['required', 'uuid', 'distinct', 'exists:students,id'],
        ];
    }
}
