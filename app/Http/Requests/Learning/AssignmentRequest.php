<?php

namespace App\Http\Requests\Learning;

use App\Models\Assignment;
use App\Models\CourseOffering;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        $assignment = $this->route('assignment');

        if (! $offering instanceof CourseOffering && $assignment instanceof Assignment) {
            $offering = $assignment->section?->courseOffering;
        }

        return $offering instanceof CourseOffering
            && Gate::allows('manageAssignments', $offering);
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $purpose = config('lms.purposes.submission');
        $mimeTypes = implode(',', $purpose['allowed_mimes']);

        return [
            'course_section_id' => [$updating ? 'sometimes' : 'required', 'required', 'uuid', 'exists:course_sections,id'],
            'title' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'submission_type' => [$updating ? 'sometimes' : 'required', 'required', Rule::in(Assignment::SUBMISSION_TYPES)],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'close_at' => ['sometimes', 'nullable', 'date'],
            'allow_late_submission' => ['sometimes', 'boolean'],
            'max_score' => [$updating ? 'sometimes' : 'required', 'required', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
            'max_attempts' => [
                $updating ? 'sometimes' : 'required',
                'required',
                'integer',
                'between:1,'.max(1, (int) config('lms.assignments.max_attempts', 10)),
            ],
            'attachments' => ['sometimes', 'array', 'max:'.(int) $purpose['max_attachments']],
            'attachments.*' => [
                'required',
                'file',
                'mimetypes:'.$mimeTypes,
                'max:'.(int) $purpose['max_size_kb'],
            ],
            'keep_attachment_ids' => [
                $updating ? 'sometimes' : 'prohibited',
                'array',
                'max:'.(int) $purpose['max_attachments'],
            ],
            'keep_attachment_ids.*' => ['required', 'uuid', 'distinct', 'exists:media_files,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'course_section_id.required' => 'Bagian kelas wajib dipilih.',
            'course_section_id.uuid' => 'Bagian kelas tidak valid.',
            'course_section_id.exists' => 'Bagian kelas tidak ditemukan.',
            'title.required' => 'Judul tugas wajib diisi.',
            'title.string' => 'Judul tugas harus berupa teks.',
            'title.max' => 'Judul tugas maksimal 200 karakter.',
            'description.string' => 'Instruksi harus berupa teks.',
            'description.max' => 'Instruksi maksimal 20.000 karakter.',
            'submission_type.required' => 'Bentuk jawaban wajib dipilih.',
            'submission_type.in' => 'Bentuk jawaban tidak valid.',
            'due_at.date' => 'Tenggat harus berupa tanggal dan waktu yang valid.',
            'close_at.date' => 'Batas akhir mutlak harus berupa tanggal dan waktu yang valid.',
            'allow_late_submission.boolean' => 'Pilihan penerimaan keterlambatan tidak valid.',
            'max_score.required' => 'Nilai maksimum wajib diisi.',
            'max_score.numeric' => 'Nilai maksimum harus berupa angka.',
            'max_score.gt' => 'Nilai maksimum harus lebih besar dari 0.',
            'max_score.max' => 'Nilai maksimum tidak boleh lebih dari 9.999,99.',
            'max_score.decimal' => 'Nilai maksimum hanya boleh memiliki dua angka di belakang koma.',
            'max_attempts.required' => 'Jumlah percobaan wajib diisi.',
            'max_attempts.integer' => 'Jumlah percobaan harus berupa bilangan bulat.',
            'max_attempts.between' => 'Jumlah percobaan berada di luar batas yang diizinkan.',
            'attachments.array' => 'Lampiran harus berupa daftar berkas.',
            'attachments.max' => 'Jumlah lampiran melebihi batas yang diizinkan.',
            'attachments.*.required' => 'Setiap lampiran harus berisi berkas.',
            'attachments.*.file' => 'Lampiran harus berupa berkas yang valid.',
            'attachments.*.mimetypes' => 'Tipe berkas lampiran tidak diizinkan.',
            'attachments.*.max' => 'Ukuran setiap lampiran maksimal 25 MB.',
            'keep_attachment_ids.prohibited' => 'Lampiran yang dipertahankan hanya dapat diisi saat mengubah tugas.',
            'keep_attachment_ids.array' => 'Daftar lampiran yang dipertahankan tidak valid.',
            'keep_attachment_ids.max' => 'Jumlah lampiran yang dipertahankan melebihi batas.',
            'keep_attachment_ids.*.uuid' => 'Identitas lampiran tidak valid.',
            'keep_attachment_ids.*.distinct' => 'Lampiran tidak boleh dipilih lebih dari sekali.',
            'keep_attachment_ids.*.exists' => 'Lampiran tidak ditemukan.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $offering = $this->route('course_offering');
            $assignment = $this->route('assignment');

            if (! $offering instanceof CourseOffering && $assignment instanceof Assignment) {
                $offering = $assignment->section?->courseOffering;
            }

            if (! $offering instanceof CourseOffering) {
                return;
            }

            $sectionId = $this->input('course_section_id', $assignment instanceof Assignment ? $assignment->course_section_id : null);
            if (! $offering->sections()->whereKey($sectionId)->exists()) {
                $validator->errors()->add('course_section_id', 'Bagian harus berasal dari kelas ini.');

                return;
            }

            $dueValue = $this->exists('due_at')
                ? $this->input('due_at')
                : ($assignment instanceof Assignment ? $assignment->due_at : null);
            $closeValue = $this->exists('close_at')
                ? $this->input('close_at')
                : ($assignment instanceof Assignment ? $assignment->close_at : null);

            if ($closeValue !== null && $closeValue !== '') {
                if ($dueValue === null || $dueValue === '') {
                    $validator->errors()->add('close_at', 'Isi tenggat sebelum menentukan batas akhir mutlak.');

                    return;
                }

                $dueAt = CarbonImmutable::parse((string) $dueValue, 'Asia/Jakarta')->utc();
                $closeAt = CarbonImmutable::parse((string) $closeValue, 'Asia/Jakarta')->utc();

                if ($closeAt->lessThanOrEqualTo($dueAt)) {
                    $validator->errors()->add('close_at', 'Batas akhir mutlak harus setelah tenggat.');

                    return;
                }
            }

            $files = $this->file('attachments', []);
            $keepIds = $this->input('keep_attachment_ids');

            if ($assignment instanceof Assignment) {
                $existingIds = $assignment->attachments()->pluck('media_file_id')->all();
                $keepIds ??= $existingIds;

                if (array_diff($keepIds, $existingIds) !== []) {
                    $validator->errors()->add('keep_attachment_ids', 'Lampiran yang dipertahankan harus milik tugas ini.');

                    return;
                }
            } else {
                $keepIds ??= [];
            }

            $maximum = (int) config('lms.purposes.submission.max_attachments', 5);
            if (count($keepIds) + count($files) > $maximum) {
                $validator->errors()->add('attachments', "Maksimal {$maximum} lampiran dapat disimpan pada satu tugas.");
            }
        }];
    }
}
