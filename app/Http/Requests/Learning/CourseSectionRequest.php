<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CourseSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        $section = $this->route('section');

        return $offering instanceof CourseOffering
            && Gate::allows('manageContent', $offering)
            && (! $section || $offering->sections()->whereKey($section->id)->exists());
    }

    public function rules(): array
    {
        $required = $this->route('section') ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
            'position' => ['sometimes', 'integer', 'min:1'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
