<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class FinalGradeUnpublishRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pencabutan wajib diisi.',
            'reason.min' => 'Alasan pencabutan minimal 10 karakter.',
            'reason.max' => 'Alasan pencabutan maksimal 500 karakter.',
        ];
    }
}
