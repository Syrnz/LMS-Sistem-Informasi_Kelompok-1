<?php

namespace App\Http\Requests\Reports;

use App\Models\StudyProgram;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ReportFilterRequest extends FormRequest
{
    /**
     * Otorisasi lewat ability policy (bukan middleware role). Prodi di luar cakupan ditolak 403,
     * bukan diabaikan diam-diam.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can('viewAcademicReports', StudyProgram::class)) {
            return false;
        }

        $programId = $this->input('study_program_id');

        if (! is_string($programId) || $programId === '') {
            return true;
        }

        $program = Str::isUuid($programId) ? StudyProgram::query()->find($programId) : null;

        if ($program === null) {
            // Prodi tidak ada: Super Admin lanjut ke validasi (422); selain itu ditolak agar tidak membocorkan keberadaan.
            return $user->hasRole('super_admin');
        }

        return $user->can('viewAcademicReports', $program);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
            'study_program_id' => ['nullable', 'uuid', 'exists:study_programs,id'],
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'semester_id.exists' => 'Semester tidak ditemukan.',
            'study_program_id.exists' => 'Program studi tidak ditemukan.',
            'q.max' => 'Kata kunci pencarian terlalu panjang.',
        ];
    }
}
