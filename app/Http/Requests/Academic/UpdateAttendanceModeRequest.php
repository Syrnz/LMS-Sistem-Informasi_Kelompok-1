<?php

namespace App\Http\Requests\Academic;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAttendanceModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('class_session');
        $offering = $this->route('course_offering');

        if (! $session instanceof ClassSession) {
            return false;
        }

        if ($offering instanceof CourseOffering && $offering->id !== $session->course_offering_id) {
            return false;
        }

        return $this->user()?->can('manageSessions', $offering ?? $session->courseOffering) ?? false;
    }

    public function rules(): array
    {
        return ['mode' => ['required', Rule::in(ClassSession::ATTENDANCE_MODES)]];
    }

    public function messages(): array
    {
        return [
            'mode.required' => 'Pilih mode presensi.',
            'mode.in' => 'Mode presensi tidak valid.',
        ];
    }
}
