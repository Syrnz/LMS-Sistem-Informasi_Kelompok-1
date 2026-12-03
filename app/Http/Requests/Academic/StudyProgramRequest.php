<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dipakai untuk membuat (POST) dan mengubah (PUT). Hanya Super Admin (permission "manage study programs"). */
class StudyProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage study programs') ?? false;
    }

    public function rules(): array
    {
        $current = $this->route('study_program');
        $required = $current ? ['sometimes', 'required'] : ['required'];

        return [
            'code' => [...$required, 'string', 'regex:/^[A-Z0-9][A-Z0-9\-]{1,19}$/', Rule::unique('study_programs', 'code')->ignore($current?->id)],
            'name' => [...$required, 'string', 'max:150'],
            'degree_level' => [...$required, Rule::in(['D3', 'D4', 'S1', 'S2', 'S3'])],
            'faculty_name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute terlalu panjang (maksimal :max karakter).',
            'boolean' => ':attribute harus bernilai ya atau tidak.',
            'code.regex' => 'Kode prodi hanya huruf besar, angka, atau tanda hubung (2-20 karakter), contoh: SI.',
            'code.unique' => 'Kode prodi sudah dipakai.',
            'degree_level.in' => 'Jenjang harus salah satu dari D3, D4, S1, S2, S3.',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'Kode prodi',
            'name' => 'Nama prodi',
            'degree_level' => 'Jenjang',
            'faculty_name' => 'Fakultas',
            'description' => 'Deskripsi',
            'is_active' => 'Status',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
