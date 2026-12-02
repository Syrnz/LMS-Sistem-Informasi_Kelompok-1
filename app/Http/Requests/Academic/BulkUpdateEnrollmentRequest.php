<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateEnrollmentRequest extends FormRequest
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
            'enrollment_ids' => ['required', 'array', 'min:1', 'max:100'],
            'enrollment_ids.*' => ['required', 'uuid', 'distinct'],
            'status' => ['required', Rule::in(['active', 'dropped', 'completed'])],
        ];
    }

    public function messages(): array
    {
        return [
            'enrollment_ids.max' => 'Maksimal 100 enrollment dapat diperbarui sekaligus.',
        ];
    }
}
