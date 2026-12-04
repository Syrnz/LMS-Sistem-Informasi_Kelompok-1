<?php

namespace App\Http\Requests\Announcements;

use App\Models\Announcement;
use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage announcements') ?? false;
    }

    public function rules(): array
    {
        $updating = $this->route('announcement') instanceof Announcement;
        $required = $updating ? 'sometimes' : 'required';
        $purpose = config('lms.purposes.announcement');
        $mimeTypes = implode(',', $purpose['allowed_mimes']);

        return [
            'category_id' => ['nullable', 'uuid', Rule::exists('announcement_categories', 'id')->where('is_active', true)],
            'course_offering_id' => ['nullable', 'uuid', Rule::exists('course_offerings', 'id')],
            'title' => [$required, 'string', 'max:200'],
            'content' => [$required, 'string', 'max:20000'],
            'scope' => [$required, Rule::in(Announcement::SCOPES)],
            'status' => [$required, Rule::in($updating ? Announcement::STATUSES : ['draft', 'published'])],
            'is_pinned' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'cover' => [
                'sometimes',
                'file',
                'image',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:5120',
            ],
            'attachments' => ['sometimes', 'array', 'max:'.(int) $purpose['max_attachments']],
            'attachments.*' => ['required', 'file', 'mimetypes:'.$mimeTypes, 'max:'.(int) $purpose['max_size_kb']],
            'keep_attachment_ids' => [$updating ? 'sometimes' : 'prohibited', 'array', 'max:'.(int) $purpose['max_attachments']],
            'keep_attachment_ids.*' => ['required', 'uuid', 'distinct', 'exists:media_files,id'],
            'keep_attachment_ids_present' => [$updating ? 'sometimes' : 'prohibited', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.exists' => 'Kategori pengumuman tidak aktif atau tidak ditemukan.',
            'title.required' => 'Judul pengumuman wajib diisi.',
            'title.max' => 'Judul pengumuman maksimal 200 karakter.',
            'content.required' => 'Isi pengumuman wajib diisi.',
            'content.max' => 'Isi pengumuman maksimal 20.000 karakter.',
            'scope.in' => 'Target pengumuman tidak valid.',
            'status.in' => 'Status pengumuman tidak valid.',
            'cover.image' => 'Sampul harus berupa gambar.',
            'cover.mimetypes' => 'Format sampul harus JPG, PNG, atau WebP.',
            'cover.max' => 'Ukuran sampul maksimal 5 MB.',
            'attachments.max' => 'Jumlah lampiran melebihi batas yang diizinkan.',
            'attachments.*.mimetypes' => 'Tipe berkas lampiran tidak diizinkan.',
            'attachments.*.max' => 'Ukuran setiap lampiran melebihi batas yang diizinkan.',
            'keep_attachment_ids.prohibited' => 'Daftar lampiran hanya dapat diisi saat mengubah pengumuman.',
            'keep_attachment_ids.*.distinct' => 'Lampiran tidak boleh dipilih lebih dari sekali.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $announcement = $this->route('announcement');
            $scope = $this->input('scope', $announcement instanceof Announcement ? $announcement->scope : null);
            $offeringId = $this->input(
                'course_offering_id',
                $announcement instanceof Announcement ? $announcement->course_offering_id : null,
            );

            if ($scope === 'program' && filled($offeringId)) {
                $validator->errors()->add('course_offering_id', 'Pengumuman prodi tidak boleh memilih kelas.');
            }

            if ($scope === 'course' && blank($offeringId)) {
                $validator->errors()->add('course_offering_id', 'Pilih kelas untuk pengumuman kelas.');

                return;
            }

            if ($scope === 'course' && filled($offeringId)) {
                $actor = $this->user();
                $query = CourseOffering::query()->whereKey($offeringId);

                if (! $actor?->hasRole('super_admin')) {
                    $query->whereHas('course', fn ($course) => $course
                        ->whereIn('study_program_id', $actor?->managedStudyProgramIds() ?? []));
                }

                if (! $query->exists()) {
                    $validator->errors()->add('course_offering_id', 'Kelas harus berada dalam program studi yang Anda kelola.');
                }
            }

            if ($announcement instanceof Announcement && $this->has('keep_attachment_ids')) {
                $existingIds = $announcement->attachments()->pluck('media_file_id')->all();
                $keepIds = (array) $this->input('keep_attachment_ids', []);

                if (array_diff($keepIds, $existingIds) !== []) {
                    $validator->errors()->add('keep_attachment_ids', 'Lampiran yang dipertahankan harus milik pengumuman ini.');
                }
            }

            $keptAttachmentCount = count((array) $this->input(
                'keep_attachment_ids',
                $announcement instanceof Announcement
                    && ! $this->boolean('keep_attachment_ids_present')
                    ? $announcement->attachments()->pluck('media_file_id')->all()
                    : [],
            ));
            $newAttachmentCount = count(array_filter(
                $this->file('attachments', []),
                fn ($file) => $file instanceof UploadedFile,
            ));

            if ($keptAttachmentCount + $newAttachmentCount > (int) config('lms.purposes.announcement.max_attachments')) {
                $validator->errors()->add(
                    'attachments',
                    'Jumlah gabungan lampiran yang dipertahankan dan baru melebihi batas.',
                );
            }
        }];
    }
}
