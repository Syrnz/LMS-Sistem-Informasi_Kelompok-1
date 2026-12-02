<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\LearningMaterial;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class LearningMaterialService
{
    private const FIELDS = ['course_section_id', 'title', 'content', 'material_type'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    /** @return Collection<int, LearningMaterial> */
    public function list(CourseOffering $offering, User $viewer): Collection
    {
        $query = LearningMaterial::query()
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator', 'attachments.mediaFile']);

        if (! $viewer->can('viewDraftContent', $offering)) {
            $query->where('status', 'published')
                ->whereHas('section', fn ($sections) => $sections->where('is_published', true))
                ->orderByRaw('COALESCE(learning_materials.published_at, learning_materials.created_at)')
                ->orderBy('learning_materials.created_at')
                ->orderBy('learning_materials.id');
        } else {
            $query->orderBy('created_at')
                ->orderBy('id');
        }

        return $query->get();
    }

    public function find(CourseOffering $offering, LearningMaterial $material): LearningMaterial
    {
        return LearningMaterial::query()
            ->whereKey($material->id)
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator', 'attachments.mediaFile'])
            ->firstOrFail();
    }

    public function create(CourseOffering $offering, array $data, User $actor): LearningMaterial
    {
        $files = $this->files($data);
        $this->validateContent($data, count($files));
        $section = $this->resolveSection($offering, $data['course_section_id']);
        $uploaded = $this->storeFiles($files, $actor);

        try {
            $material = DB::transaction(function () use ($section, $data, $actor, $uploaded) {
                $material = $section->materials()->create([
                    ...Arr::only($data, ['title', 'content', 'material_type']),
                    'status' => 'draft',
                    'published_at' => null,
                    'created_by' => $actor->id,
                ]);

                $this->attachMedia($material, $uploaded);
                $this->audit->log('learning_material.created', 'learning', $material, null, $this->snapshot($material), $actor->id);

                return $material;
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $material->load(['section', 'creator', 'attachments.mediaFile']);
    }

    public function update(
        CourseOffering $offering,
        LearningMaterial $material,
        array $data,
        User $actor,
    ): LearningMaterial {
        $material = $this->find($offering, $material);
        $files = $this->files($data);
        $keepIds = array_key_exists('keep_attachment_ids', $data)
            ? array_values($data['keep_attachment_ids'] ?? [])
            : $material->attachments->pluck('media_file_id')->all();
        $this->assertAttachmentsBelongToMaterial($material, $keepIds);
        $this->validateContent($data, count($files) + ($data['material_type'] === 'file' ? count($keepIds) : 0));
        $section = $this->resolveSection($offering, $data['course_section_id']);
        $uploaded = $data['material_type'] === 'file' ? $this->storeFiles($files, $actor) : [];
        $removed = [];

        try {
            $material = DB::transaction(function () use ($material, $section, $data, $actor, $keepIds, $uploaded, &$removed) {
                $material = LearningMaterial::query()
                    ->whereKey($material->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $old = $this->snapshot($material);
                $retainedIds = $data['material_type'] === 'file' ? $keepIds : [];
                $selectedIds = array_merge($retainedIds, collect($uploaded)->pluck('id')->all());
                $removed = $material->attachments()
                    ->whereNotIn('media_file_id', $retainedIds)
                    ->with('mediaFile')
                    ->get()
                    ->pluck('mediaFile')
                    ->filter()
                    ->all();

                $material->fill([
                    ...Arr::only($data, ['title', 'content', 'material_type']),
                    'course_section_id' => $section->id,
                ]);
                if ($data['material_type'] === 'file' && ! array_key_exists('content', $data)) {
                    $material->content = null;
                }
                $material->save();
                $material->attachments()->delete();
                $this->attachMedia($material, MediaFile::query()->whereIn('id', $selectedIds)->get());
                $this->audit->log('learning_material.updated', 'learning', $material, $old, $this->snapshot($material->refresh()), $actor->id);

                return $material;
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        $this->cleanupUnattached(collect($removed), $actor);

        return $material->load(['section', 'creator', 'attachments.mediaFile']);
    }

    public function publish(LearningMaterial $material, User $actor): LearningMaterial
    {
        return $this->changeStatus($material, $actor, 'published');
    }

    public function unpublish(LearningMaterial $material, User $actor): LearningMaterial
    {
        return $this->changeStatus($material, $actor, 'draft');
    }

    public function archive(LearningMaterial $material, User $actor): LearningMaterial
    {
        return $this->changeStatus($material, $actor, 'archived');
    }

    public function delete(LearningMaterial $material, User $actor): void
    {
        $removed = DB::transaction(function () use ($material, $actor) {
            $material = LearningMaterial::query()->lockForUpdate()->findOrFail($material->id);
            $removed = $material->attachments()->with('mediaFile')->get()->pluck('mediaFile')->filter();
            $old = $this->snapshot($material);
            $material->attachments()->delete();
            $material->delete();
            $this->audit->log('learning_material.deleted', 'learning', $material, $old, null, $actor->id);

            return $removed;
        });

        $this->cleanupUnattached($removed, $actor);
    }

    public function removeAttachment(LearningMaterial $material, MediaFile $media, User $actor): void
    {
        $removed = DB::transaction(function () use ($material, $media, $actor) {
            $material = LearningMaterial::query()->lockForUpdate()->findOrFail($material->id);
            $material->load('attachments');

            if (! $material->attachments->contains('media_file_id', $media->id)) {
                throw ValidationException::withMessages(['media_file' => 'Berkas tidak terlampir pada materi ini.']);
            }

            if ($material->material_type === 'file' && $material->attachments->count() <= 1) {
                throw ValidationException::withMessages(['media_file' => 'Materi tipe berkas wajib memiliki minimal satu lampiran.']);
            }

            $material->attachments()->where('media_file_id', $media->id)->delete();
            $this->audit->log(
                'learning_material.updated',
                'learning',
                $material,
                ['attachment_ids' => [$media->id]],
                ['attachment_ids' => []],
                $actor->id,
            );

            return $media;
        });

        $this->cleanupUnattached(collect([$removed]), $actor);
    }

    private function changeStatus(LearningMaterial $material, User $actor, string $status): LearningMaterial
    {
        return DB::transaction(function () use ($material, $actor, $status) {
            $material = LearningMaterial::query()->lockForUpdate()->findOrFail($material->id);

            if ($status === 'published' && $material->material_type === 'file' && ! $material->attachments()->exists()) {
                throw ValidationException::withMessages([
                    'material' => 'Materi tipe berkas membutuhkan minimal satu lampiran sebelum diterbitkan.',
                ]);
            }

            $old = $this->snapshot($material);
            $material->update([
                'status' => $status,
                'published_at' => match ($status) {
                    'published' => $material->published_at ?? now(),
                    'draft' => null,
                    default => $material->published_at,
                },
            ]);
            $action = match ($status) {
                'published' => 'learning_material.published',
                'archived' => 'learning_material.archived',
                default => 'learning_material.updated',
            };
            $this->audit->log($action, 'learning', $material, $old, $this->snapshot($material->refresh()), $actor->id);

            return $material->load(['section', 'creator', 'attachments.mediaFile']);
        });
    }

    /** @param array<int, UploadedFile> $files */
    private function validateContent(array $data, int $attachmentCount): void
    {
        $type = $data['material_type'] ?? '';

        if (! in_array($type, ['text', 'file', 'video_link', 'external_link'], true)) {
            throw ValidationException::withMessages(['material_type' => 'Tipe materi tidak valid.']);
        }

        if ($type !== 'file' && $attachmentCount > 0) {
            throw ValidationException::withMessages(['attachments' => 'Lampiran hanya dapat ditambahkan pada materi tipe berkas.']);
        }

        if ($type === 'file') {
            $maximum = (int) config('lms.purposes.material.max_attachments', 5);

            if ($attachmentCount < 1 || $attachmentCount > $maximum) {
                throw ValidationException::withMessages([
                    'attachments' => "Materi berkas harus memiliki 1 sampai {$maximum} lampiran.",
                ]);
            }

            return;
        }

        if (blank($data['content'] ?? null)) {
            throw ValidationException::withMessages(['content' => 'Konten wajib diisi untuk tipe materi ini.']);
        }

        if (in_array($type, ['video_link', 'external_link'], true)
            && filter_var($data['content'], FILTER_VALIDATE_URL) === false) {
            throw ValidationException::withMessages(['content' => 'Konten harus berupa URL yang valid.']);
        }
    }

    /** @return array<int, UploadedFile> */
    private function files(array $data): array
    {
        return array_values(array_filter(
            $data['attachments'] ?? [],
            fn ($file) => $file instanceof UploadedFile,
        ));
    }

    /** @param array<int, UploadedFile> $files
     * @return \Illuminate\Support\Collection<int, MediaFile>
     */
    private function storeFiles(array $files, User $actor): \Illuminate\Support\Collection
    {
        $uploaded = collect();

        try {
            foreach ($files as $file) {
                $uploaded->push($this->mediaStorage->store($file, 'material', $actor));
            }
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $uploaded;
    }

    private function resolveSection(CourseOffering $offering, string $sectionId): CourseSection
    {
        return $offering->sections()->whereKey($sectionId)->firstOrFail();
    }

    /** @param array<int, string> $mediaIds */
    private function assertAttachmentsBelongToMaterial(LearningMaterial $material, array $mediaIds): void
    {
        $existing = $material->attachments()->whereIn('media_file_id', $mediaIds)->count();

        if ($existing !== count(array_unique($mediaIds))) {
            throw ValidationException::withMessages([
                'keep_attachment_ids' => 'Satu atau beberapa lampiran tidak termasuk materi ini.',
            ]);
        }
    }

    /** @param iterable<MediaFile> $mediaFiles */
    private function attachMedia(LearningMaterial $material, iterable $mediaFiles): void
    {
        foreach ($mediaFiles as $media) {
            $material->attachments()->create([
                'media_file_id' => $media->id,
                'created_at' => now(),
            ]);
        }
    }

    /** @param iterable<MediaFile> $mediaFiles */
    private function cleanupUnattached(iterable $mediaFiles, User $actor): void
    {
        foreach ($mediaFiles as $media) {
            if ($media instanceof MediaFile && $media->exists && ! $this->mediaStorage->isAttached($media)) {
                $this->mediaStorage->delete($media, $actor);
            }
        }
    }

    private function snapshot(LearningMaterial $material): array
    {
        return Arr::only($material->getAttributes(), [
            'course_section_id',
            'title',
            'content',
            'material_type',
            'status',
            'published_at',
            'created_by',
        ]);
    }
}
