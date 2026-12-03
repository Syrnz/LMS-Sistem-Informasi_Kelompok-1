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
            'attendance_open_at' => ['sometimes', 'nullable', 'date'],
            'attendance_close_at' => ['sometimes', 'nullable', 'date'],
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

            $open = $this->input('attendance_open_at', $session?->attendance_open_at);
            $close = $this->input('attendance_close_at', $session?->attendance_close_at);
            if (($open === null) !== ($close === null)
                || ($open && $close && CarbonImmutable::parse($close)->lessThanOrEqualTo(CarbonImmutable::parse($open)))) {
                $validator->errors()->add('attendance_close_at', 'Waktu penutupan presensi harus setelah waktu pembukaan. Isi kedua waktu atau kosongkan keduanya.');

                return;
            }

            $mode = $this->input('attendance_mode', $session?->attendance_mode ?? 'manual');
            if ($mode === 'self_checkin' && (! $open || ! $close)) {
                $validator->errors()->add('attendance_open_at', 'Mode check-in mandiri wajib memiliki waktu buka dan tutup presensi.');
            }
        }];
    }
}
