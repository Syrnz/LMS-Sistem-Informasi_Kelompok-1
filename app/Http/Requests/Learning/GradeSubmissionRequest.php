<?php

namespace App\Http\Requests\Learning;

use Illuminate\Foundation\Http\FormRequest;

class GradeSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'score' => ['required', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            'feedback' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'score.required' => 'Nilai wajib diisi.',
            'score.numeric' => 'Nilai harus berupa angka.',
            'score.min' => 'Nilai tidak boleh kurang dari 0.',
            'score.max' => 'Nilai tidak boleh lebih dari 9.999,99.',
            'score.decimal' => 'Nilai hanya boleh memiliki maksimal dua angka di belakang koma.',
            'feedback.string' => 'Umpan balik harus berupa teks.',
            'feedback.max' => 'Umpan balik maksimal 10.000 karakter.',
        ];
    }
}
