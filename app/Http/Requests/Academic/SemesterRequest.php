<?php

namespace App\Http\Requests\Academic;

use App\Models\AcademicYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Dipakai untuk membuat (POST) dan mengubah (PUT, boleh sebagian). Nama semester dibuat otomatis. */
class SemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage academic data') ?? false;
    }

    public function rules(): array
    {
        $current = $this->route('semester');
        $required = $current ? ['sometimes', 'required'] : ['required'];
        $yearId = $this->input('academic_year_id', $current?->academic_year_id);

        return [
            'academic_year_id' => [...$required, 'uuid', Rule::exists('academic_years', 'id')],
            'code' => [
                ...$required,
                Rule::in(['ganjil', 'genap', 'pendek']),
                Rule::unique('semesters', 'code')->where('academic_year_id', $yearId)->ignore($current?->id),
            ],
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

            $current = $this->route('semester');
            $start = $this->input('start_date', $current?->start_date?->toDateString());
            $end = $this->input('end_date', $current?->end_date?->toDateString());

            if ($end <= $start) {
                $validator->errors()->add('end_date', 'Tanggal selesai harus setelah tanggal mulai.');

                return;
            }

            $year = AcademicYear::find($this->input('academic_year_id', $current?->academic_year_id));

            if ($year && ($start < $year->start_date->toDateString() || $end > $year->end_date->toDateString())) {
                $validator->errors()->add('start_date', sprintf(
                    'Rentang semester harus berada dalam tahun akademik %s (%s s.d. %s).',
                    $year->name,
                    $year->start_date->format('d/m/Y'),
                    $year->end_date->format('d/m/Y'),
                ));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'uuid' => ':attribute tidak valid.',
            'boolean' => ':attribute harus bernilai ya atau tidak.',
            'date_format' => ':attribute harus berformat TTTT-BB-HH.',
            'academic_year_id.exists' => 'Tahun akademik tidak ditemukan.',
            'code.in' => 'Jenis semester harus ganjil, genap, atau pendek.',
            'code.unique' => 'Tahun akademik ini sudah memiliki semester dengan jenis tersebut.',
        ];
    }

    public function attributes(): array
    {
        return [
            'academic_year_id' => 'Tahun akademik',
            'code' => 'Jenis semester',
            'start_date' => 'Tanggal mulai',
            'end_date' => 'Tanggal selesai',
            'is_active' => 'Status',
        ];
    }
}
