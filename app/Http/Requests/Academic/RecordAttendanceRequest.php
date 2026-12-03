<?php

namespace App\Http\Requests\Academic;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;

class RecordAttendanceRequest extends FormRequest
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

        $offering ??= $session->courseOffering;

        return $offering instanceof CourseOffering
            && ($this->user()?->can('manageSessions', $offering) ?? false);
    }

    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'entries.required' => 'Pilih minimal satu peserta untuk dicatat.',
            'entries.max' => 'Maksimal 200 peserta dapat dicatat sekaligus.',
        ];
    }
}
