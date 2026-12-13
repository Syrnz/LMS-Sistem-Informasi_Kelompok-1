<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AssessmentScoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');

        return $offering instanceof CourseOffering
            && Gate::allows('manageGrading', $offering);
    }

    public function rules(): array
    {
        return [
            'scores' => ['required', 'array', 'min:1', 'max:1000'],
            'scores.*.student_id' => ['required', 'uuid', 'distinct'],
            'scores.*.score' => ['present', 'nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'scores.*.feedback' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'scores.required' => 'Data nilai wajib diisi.',
            'scores.max' => 'Maksimal 1000 mahasiswa per penyimpanan.',
            'scores.*.student_id.required' => 'Mahasiswa wajib diisi.',
            'scores.*.student_id.uuid' => 'Mahasiswa tidak valid.',
            'scores.*.student_id.distinct' => 'Mahasiswa yang sama muncul lebih dari satu kali.',
            'scores.*.score.present' => 'Nilai harus dikirim (kosongkan untuk menghapus).',
            'scores.*.score.numeric' => 'Nilai harus berupa angka.',
            'scores.*.score.min' => 'Nilai tidak boleh negatif.',
            'scores.*.score.decimal' => 'Nilai maksimal 2 angka di belakang koma.',
            'scores.*.feedback.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
