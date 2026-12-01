<?php

namespace App\Http\Requests\Academic;

use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OfferingScheduleRequest extends FormRequest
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

        $schedule = $this->route('offering_schedule');

        return ! $schedule instanceof OfferingSchedule
            || $offering->schedules()->whereKey($schedule->id)->exists();
    }

    public function rules(): array
    {
        $schedule = $this->route('offering_schedule');
        $required = $schedule ? ['sometimes', 'required'] : ['required'];

        return [
            'day_of_week' => [...$required, 'integer', Rule::in(range(1, 7))],
            'start_time' => [...$required, 'date_format:H:i'],
            'end_time' => [...$required, 'date_format:H:i'],
            'room' => ['sometimes', 'nullable', 'string', 'max:100'],
            'meeting_link' => ['sometimes', 'nullable', 'url'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $schedule = $this->route('offering_schedule');
            $offering = $this->route('course_offering');
            $start = $this->input('start_time', $schedule?->start_time);
            $end = $this->input('end_time', $schedule?->end_time);
            $room = $this->input('room', $schedule?->room);
            $meetingLink = $this->input('meeting_link', $schedule?->meeting_link);

            if ($end <= $start) {
                $validator->errors()->add('end_time', 'Waktu selesai harus setelah waktu mulai.');

                return;
            }

            if ($offering->delivery_mode === 'offline' && blank($room)) {
                $validator->errors()->add('room', 'Ruang wajib diisi untuk kelas luring.');
            }

            if ($offering->delivery_mode === 'online' && blank($meetingLink)) {
                $validator->errors()->add('meeting_link', 'Tautan pertemuan wajib diisi untuk kelas daring.');
            }

            if ($offering->delivery_mode === 'hybrid' && blank($room) && blank($meetingLink)) {
                $validator->errors()->add('room', 'Isi ruang atau tautan pertemuan untuk kelas hybrid.');
            }
        }];
    }
}
