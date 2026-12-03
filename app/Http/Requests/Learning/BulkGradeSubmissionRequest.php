<?php

namespace App\Http\Requests\Learning;

use Illuminate\Foundation\Http\FormRequest;

class BulkGradeSubmissionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $entries = $this->input('entries');
        if (! is_array($entries)) {
            return;
        }

        if ($this->exists('selected_submission_ids_present')) {
            $selectedIds = array_map(
                'strval',
                array_filter(
                    (array) $this->input('selected_submission_ids', []),
                    fn ($id) => is_string($id) || is_int($id),
                ),
            );
            $entries = array_filter(
                $entries,
                fn ($entry) => is_array($entry)
                    && in_array((string) ($entry['assignment_submission_id'] ?? ''), $selectedIds, true),
            );
        }

        $entries = array_values($entries);

        $this->merge([
            'entries' => $entries,
            'selected_submission_ids' => null,
            'selected_submission_ids_present' => null,
        ]);
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1', 'max:200'],
            'entries.*.assignment_submission_id' => ['required', 'uuid', 'distinct'],
            'entries.*.score' => ['required', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            'entries.*.feedback' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }

    public function messages(): array
    {
        return [
            'entries.required' => 'Pilih minimal satu pengumpulan untuk dinilai.',
            'entries.array' => 'Daftar pengumpulan tidak valid.',
            'entries.min' => 'Pilih minimal satu pengumpulan untuk dinilai.',
            'entries.max' => 'Maksimal 200 pengumpulan dapat dinilai sekaligus.',
            'entries.*.assignment_submission_id.required' => 'Identitas pengumpulan wajib tersedia.',
            'entries.*.assignment_submission_id.uuid' => 'Identitas pengumpulan tidak valid.',
            'entries.*.assignment_submission_id.distinct' => 'Pengumpulan yang sama tidak boleh dipilih lebih dari sekali.',
            'entries.*.score.required' => 'Nilai wajib diisi.',
            'entries.*.score.numeric' => 'Nilai harus berupa angka.',
            'entries.*.score.min' => 'Nilai tidak boleh kurang dari 0.',
            'entries.*.score.max' => 'Nilai tidak boleh lebih dari 9.999,99.',
            'entries.*.score.decimal' => 'Nilai hanya boleh memiliki maksimal dua angka di belakang koma.',
            'entries.*.feedback.string' => 'Umpan balik harus berupa teks.',
            'entries.*.feedback.max' => 'Umpan balik maksimal 10.000 karakter.',
        ];
    }
}
