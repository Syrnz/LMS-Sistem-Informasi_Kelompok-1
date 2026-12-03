<?php

namespace App\Http\Requests\Academic;

use App\Models\ClassSession;
use App\Models\CourseOffering;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ClassSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        if (! $offering instanceof CourseOffering || ! $this->user()?->can('manageSessions', $offering)) {
            return false;
        }

        $session = $this->route('class_session');

        return ! $session instanceof ClassSession
            || $offering->classSessions()->whereKey($session->id)->exists();
    }

    public function rules(): array
    {
        $session = $this->route('class_session');
        $required = $session ? ['sometimes', 'required'] : ['required'];

        return [
            'meeting_number' => [...$required, 'integer', 'between:1,32767'],
            'title' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string'],
            'start_at' => [...$required, 'date'],
            'end_at' => [...$required, 'date'],
            'room' => ['sometimes', 'nullable', 'string', 'max:100'],
            'meeting_link' => ['sometimes', 'nullable', 'url'],
            'attendance_mode' => [...$required, Rule::in(ClassSession::ATTENDANCE_MODES)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $session = $this->route('class_session');
            $start = $this->input('start_at', $session?->start_at);
            $end = $this->input('end_at', $session?->end_at);
            if ($start && $end && CarbonImmutable::parse($end)->lessThanOrEqualTo(CarbonImmutable::parse($start))) {
                $validator->errors()->add('end_at', 'Waktu selesai harus setelah waktu mulai.');

                return;
            }

        }];
    }
}
