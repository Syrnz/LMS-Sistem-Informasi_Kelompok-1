<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use App\Models\LearningMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LearningMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        $material = $this->route('material');

        return $offering instanceof CourseOffering
            && Gate::allows('manageContent', $offering)
            && (! $material instanceof LearningMaterial
                || $material->section()->where('course_offering_id', $offering->id)->exists());
    }

    public function rules(): array
    {
        $material = $this->route('material');
        $purpose = config('lms.purposes.material');
        $mimeTypes = implode(',', $purpose['allowed_mimes']);

        return [
            'course_section_id' => ['required', 'uuid', 'exists:course_sections,id'],
            'title' => ['required', 'string', 'max:200'],
            'material_type' => ['required', Rule::in(['text', 'file', 'video_link', 'external_link'])],
            'content' => [
                Rule::requiredIf(in_array($this->input('material_type'), ['text', 'video_link', 'external_link'], true)),
                'nullable',
                'string',
                Rule::when(in_array($this->input('material_type'), ['video_link', 'external_link'], true), ['url']),
            ],
            'attachments' => ['sometimes', 'array', 'max:'.(int) $purpose['max_attachments']],
            'attachments.*' => [
                'required',
                'file',
                'mimetypes:'.$mimeTypes,
                'max:'.(int) $purpose['max_size_kb'],
            ],
            'keep_attachment_ids' => [$material instanceof LearningMaterial ? 'sometimes' : 'prohibited', 'array', 'max:'.(int) $purpose['max_attachments']],
            'keep_attachment_ids.*' => ['required', 'uuid', 'distinct', 'exists:media_files,id'],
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
            $sectionId = $this->input('course_section_id');

            if (! $offering->sections()->whereKey($sectionId)->exists()) {
                $validator->errors()->add('course_section_id', 'Bagian harus berasal dari kelas ini.');

                return;
            }

            $type = $this->input('material_type');
            $files = $this->file('attachments', []);

            if ($type !== 'file' && $files !== []) {
                $validator->errors()->add('attachments', 'Lampiran hanya dapat ditambahkan pada materi tipe berkas.');

                return;
            }

            if ($type !== 'file') {
                return;
            }

            $material = $this->route('material');
            $keepIds = $this->input('keep_attachment_ids');

            if ($material instanceof LearningMaterial) {
                $existingIds = $material->attachments()->pluck('media_file_id')->all();
                $keepIds ??= $existingIds;

                if (array_diff($keepIds, $existingIds) !== []) {
                    $validator->errors()->add('keep_attachment_ids', 'Lampiran yang dipertahankan harus milik materi ini.');

                    return;
                }
            } else {
                $keepIds ??= [];
            }

            $count = count($keepIds) + count($files);
            $maximum = (int) config('lms.purposes.material.max_attachments', 5);

            if ($count < 1 || $count > $maximum) {
                $validator->errors()->add('attachments', "Materi berkas harus memiliki 1 sampai {$maximum} lampiran.");
            }
        }];
    }
}
