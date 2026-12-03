<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;

class SelfCheckinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('mahasiswa') === true
            && $this->user()->student !== null;
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:12']];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Masukkan kode presensi.',
            'code.string' => 'Kode presensi harus berupa teks.',
            'code.max' => 'Kode presensi maksimal 12 karakter.',
        ];
    }
}
