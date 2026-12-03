<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEnrollmentRequest extends FormRequest
{
    public function authorize(AcademicScopeService $scope): bool
    {
        if (! $this->user()?->can('manage academic data')) {
            return false;
        }

        $offering = $this->route('course_offering');
        $enrollment = $this->route('enrollment');

        if (! $offering instanceof CourseOffering || ! $enrollment instanceof Enrollment) {
            return false;
        }

        $scope->assertOfferingAccess($this->user(), $offering);

        return $offering->enrollments()->whereKey($enrollment->id)->exists();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['active', 'dropped', 'completed'])],
        ];
    }
}
