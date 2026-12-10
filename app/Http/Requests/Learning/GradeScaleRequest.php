<?php

namespace App\Http\Requests\Learning;

use App\Models\GradeScaleEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GradeScaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage study programs') === true;
    }

    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'size:'.count(GradeScaleEntry::LETTERS)],
            'entries.*.letter' => ['required', 'string', 'distinct', Rule::in(GradeScaleEntry::LETTERS)],
            'entries.*.min_score' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'entries.*.grade_point' => ['required', 'numeric', 'between:0,4', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'entries.required' => 'Data skala nilai wajib diisi.',
            'entries.size' => 'Skala nilai harus memuat tepat '.count(GradeScaleEntry::LETTERS).' huruf (A, AB, B, BC, C, D, E).',
            'entries.*.letter.distinct' => 'Setiap huruf hanya boleh muncul satu kali.',
            'entries.*.letter.in' => 'Huruf nilai tidak dikenal.',
            'entries.*.min_score.required' => 'Batas bawah nilai wajib diisi.',
            'entries.*.min_score.numeric' => 'Batas bawah nilai harus berupa angka.',
            'entries.*.min_score.between' => 'Batas bawah nilai harus antara 0 dan 100.',
            'entries.*.min_score.decimal' => 'Batas bawah nilai maksimal 2 angka di belakang koma.',
            'entries.*.grade_point.required' => 'Bobot angka wajib diisi.',
            'entries.*.grade_point.numeric' => 'Bobot angka harus berupa angka.',
            'entries.*.grade_point.between' => 'Bobot angka harus antara 0 dan 4.',
            'entries.*.grade_point.decimal' => 'Bobot angka maksimal 2 angka di belakang koma.',
        ];
    }
}
