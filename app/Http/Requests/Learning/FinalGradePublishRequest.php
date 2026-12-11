<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class FinalGradePublishRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');

        return $offering instanceof CourseOffering
            && Gate::allows('publishGrades', $offering);
    }

    public function rules(): array
    {
        return [
            'confirm_incomplete' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirm_incomplete.boolean' => 'Konfirmasi publikasi tidak valid.',
        ];
    }
}
