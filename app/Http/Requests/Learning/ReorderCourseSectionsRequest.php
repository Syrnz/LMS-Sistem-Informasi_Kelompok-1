<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReorderCourseSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');

        return $offering instanceof CourseOffering && Gate::allows('manageContent', $offering);
    }

    public function rules(): array
    {
        return [
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
