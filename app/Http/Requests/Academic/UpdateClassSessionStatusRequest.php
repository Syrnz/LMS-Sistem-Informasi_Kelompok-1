<?php

namespace App\Http\Requests\Academic;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassSessionStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        $session = $this->route('class_session');

        return $offering instanceof CourseOffering
            && $session instanceof ClassSession
            && $offering->classSessions()->whereKey($session->id)->exists()
            && (bool) $this->user()?->can('manageSessions', $offering);
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::in(ClassSession::STATUSES)]];
    }
}
