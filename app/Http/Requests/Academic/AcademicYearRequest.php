<?php

namespace App\Http\Requests\Academic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Dipakai untuk membuat (POST) dan mengubah (PUT, boleh sebagian). Permission "manage academic data". */
class AcademicYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage academic data') ?? false;
    }

    public function rules(): array
    {
        $current = $this->route('academic_year');
        $required = $current ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => [...$required, 'string', 'regex:/^\d{4}\/\d{4}$/', Rule::unique('academic_years', 'name')->ignore($current?->id)],
            'start_date' => [...$required, 'date_format:Y-m-d'],
            'end_date' => [...$required, 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $current = $this->route('academic_year');
            $start = $this->input('start_date', $current?->start_date?->toDateString());
            $end = $this->input('end_date', $current?->end_date?->toDateString());

            if ($start !== null && $end !== null && $end <= $start) {
                $validator->errors()->add('end_date', 'Tanggal selesai harus setelah tanggal mulai.');
            }

            $name = $this->input('name');
            if ($name !== null) {
                [$from, $to] = array_map('intval', explode('/', $name));

                if ($to !== $from + 1) {
                    $validator->errors()->add('name', 'Tahun akademik harus berurutan, contoh: 2025/2026.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'boolean' => ':attribute harus bernilai ya atau tidak.',
            'date_format' => ':attribute harus berformat TTTT-BB-HH.',
            'name.regex' => 'Nama harus berformat 2025/2026.',
            'name.unique' => 'Tahun akademik ini sudah ada.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama',
            'start_date' => 'Tanggal mulai',
            'end_date' => 'Tanggal selesai',
            'is_active' => 'Status',
        ];
    }
}
