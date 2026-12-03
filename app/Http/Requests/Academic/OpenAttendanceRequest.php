<?php

namespace App\Http\Requests\Academic;

use App\Models\ClassSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OpenAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('class_session');

        return $session instanceof ClassSession
            && ($this->user()?->can('manageSessions', $session->courseOffering) ?? false);
    }

    public function rules(): array
    {
        return [
            'close_at' => ['sometimes', 'nullable', 'date'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->filled('close_at') && $this->filled('duration_minutes')) {
                $validator->errors()->add('duration_minutes', 'Isi waktu penutupan atau durasi, bukan keduanya.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'close_at.date' => 'Waktu penutupan harus berupa tanggal dan waktu yang valid.',
            'duration_minutes.integer' => 'Durasi harus berupa angka bulat dalam menit.',
            'duration_minutes.between' => 'Durasi harus antara 1 dan 1440 menit.',
        ];
    }
}
