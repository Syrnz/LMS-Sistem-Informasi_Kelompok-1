<?php

namespace App\Http\Requests\Events;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage events') ?? false;
    }

    public function rules(): array
    {
        $updating = $this->route('event') instanceof Event;

        return [
            'title' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'event_type' => [$updating ? 'sometimes' : 'required', Rule::in(Event::TYPES)],
            'organizer' => ['sometimes', 'nullable', 'string', 'max:150'],
            'location' => ['sometimes', 'nullable', 'string', 'max:200'],
            'online_url' => ['sometimes', 'nullable', 'url:https', 'max:2000'],
            'start_at' => [$updating ? 'sometimes' : 'required', 'date'],
            'end_at' => [$updating ? 'sometimes' : 'required', 'date'],
            'registration_required' => ['sometimes', 'boolean'],
            'registration_open_at' => ['sometimes', 'nullable', 'date'],
            'registration_close_at' => ['sometimes', 'nullable', 'date'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'gt:0'],
            'status' => [$updating ? 'sometimes' : 'required', Rule::in(Event::STATUSES)],
            'poster' => ['sometimes', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul kegiatan wajib diisi.',
            'title.max' => 'Judul kegiatan maksimal 200 karakter.',
            'event_type.in' => 'Jenis kegiatan tidak valid.',
            'online_url.url' => 'Tautan daring harus menggunakan alamat HTTPS yang valid.',
            'start_at.required' => 'Waktu mulai wajib diisi.',
            'start_at.date' => 'Waktu mulai tidak valid.',
            'end_at.required' => 'Waktu selesai wajib diisi.',
            'end_at.date' => 'Waktu selesai tidak valid.',
            'capacity.gt' => 'Kuota harus lebih besar dari nol.',
            'status.in' => 'Status kegiatan tidak valid.',
            'poster.mimetypes' => 'Format poster harus JPG, PNG, atau WebP.',
            'poster.max' => 'Ukuran poster maksimal 5 MB.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $event = $this->route('event');
            $start = $this->input('start_at', $event instanceof Event ? $event->start_at : null);
            $end = $this->input('end_at', $event instanceof Event ? $event->end_at : null);

            if ($start !== null && $end !== null
                && CarbonImmutable::parse($end, 'Asia/Jakarta')
                    ->lessThanOrEqualTo(CarbonImmutable::parse($start, 'Asia/Jakarta'))) {
                $validator->errors()->add('end_at', 'Waktu selesai harus setelah waktu mulai.');
            }

            $registrationOpen = $this->input(
                'registration_open_at',
                $event instanceof Event ? $event->registration_open_at : null,
            );
            $registrationClose = $this->input(
                'registration_close_at',
                $event instanceof Event ? $event->registration_close_at : null,
            );

            if (($registrationOpen === null) !== ($registrationClose === null)) {
                $validator->errors()->add('registration_close_at', 'Waktu buka dan tutup pendaftaran harus diisi berpasangan.');
            } elseif ($registrationOpen !== null
                && CarbonImmutable::parse($registrationClose, 'Asia/Jakarta')
                    ->lessThanOrEqualTo(CarbonImmutable::parse($registrationOpen, 'Asia/Jakarta'))) {
                $validator->errors()->add('registration_close_at', 'Pendaftaran harus ditutup setelah dibuka.');
            }
        }];
    }
}
