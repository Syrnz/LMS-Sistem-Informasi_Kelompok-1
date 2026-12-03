<?php

namespace App\Http\Requests\Learning;

use App\Models\Assignment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SubmissionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->header('Idempotency-Key') !== null) {
            $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->hasRole('mahasiswa') === true
            && $this->user()->student !== null;
    }

    public function rules(): array
    {
        $purpose = config('lms.purposes.submission');

        return [
            'idempotency_key' => ['required', 'uuid'],
            'text' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'files' => ['sometimes', 'array', 'max:'.(int) $purpose['max_attachments']],
            'files.*' => [
                'required',
                'file',
                'mimetypes:'.implode(',', $purpose['allowed_mimes']),
                'max:'.(int) $purpose['max_size_kb'],
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Kunci permintaan pengumpulan wajib tersedia. Muat ulang halaman tugas.',
            'idempotency_key.uuid' => 'Kunci permintaan pengumpulan tidak valid.',
            'text.string' => 'Jawaban teks harus berupa teks.',
            'text.max' => 'Jawaban teks maksimal 100.000 karakter.',
            'files.array' => 'Lampiran jawaban harus berupa daftar berkas.',
            'files.max' => 'Maksimal 5 berkas dapat diunggah untuk satu percobaan.',
            'files.*.required' => 'Setiap lampiran harus berisi berkas.',
            'files.*.file' => 'Lampiran harus berupa berkas yang valid.',
            'files.*.mimetypes' => 'Tipe berkas jawaban tidak diizinkan.',
            'files.*.max' => 'Ukuran setiap berkas maksimal 25 MB.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $assignment = $this->route('assignment');
            if (! $assignment instanceof Assignment) {
                return;
            }

            $text = trim((string) $this->input('text', ''));
            $files = $this->file('files', []);
            $hasText = $text !== '';
            $hasFiles = count($files) > 0;

            if ($assignment->submission_type === 'file' && (! $hasFiles || $hasText)) {
                $validator->errors()->add('files', $hasFiles
                    ? 'Tugas ini hanya menerima berkas, bukan jawaban teks.'
                    : 'Unggah minimal satu berkas untuk tugas ini.');
            } elseif ($assignment->submission_type === 'text' && (! $hasText || $hasFiles)) {
                $validator->errors()->add('text', $hasFiles
                    ? 'Tugas ini hanya menerima jawaban teks, bukan berkas.'
                    : 'Isi jawaban teks untuk tugas ini.');
            } elseif ($assignment->submission_type === 'both' && ! $hasText && ! $hasFiles) {
                $validator->errors()->add('text', 'Isi jawaban teks atau lampirkan minimal satu berkas.');
            }
        }];
    }
}
