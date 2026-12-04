<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseSectionService
{
    private const FIELDS = ['title', 'description', 'position', 'is_published'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, CourseSection> */
    public function list(CourseOffering $offering, ?User $viewer = null, bool $studentPreview = false): Collection
    {
        $query = $offering->sections();

        if ($studentPreview || ($viewer && ! $viewer->can('viewDraftContent', $offering))) {
            $query->where('is_published', true)
                ->with(['materials' => fn ($materials) => $materials
                    ->where('status', 'published')
                    ->reorder()
                    ->orderByRaw('COALESCE(learning_materials.published_at, learning_materials.created_at)')
                    ->orderBy('learning_materials.created_at')
                    ->orderBy('learning_materials.id')
                    ->with('attachments.mediaFile')]);
        } else {
            $query->with('materials.attachments.mediaFile');
        }

        return $query->get();
    }

    public function create(CourseOffering $offering, array $data, User $actor): CourseSection
    {
        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $data['position'] ??= ((int) $offering->sections()->max('position')) + 1;
            $data['is_published'] ??= false;

            $section = $offering->sections()->create(Arr::only($data, self::FIELDS));
            $this->audit->log('course_section.created', 'learning', $section, null, $this->snapshot($section), $actor->id);

            return $section;
        });
    }

    public function update(CourseOffering $offering, CourseSection $section, array $data, User $actor): CourseSection
    {
        return DB::transaction(function () use ($offering, $section, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $section = $offering->sections()->lockForUpdate()->findOrFail($section->id);
            $old = $this->snapshot($section);
            $section->fill(Arr::only($data, self::FIELDS))->save();
            $this->audit->log('course_section.updated', 'learning', $section, $old, $this->snapshot($section->refresh()), $actor->id);

            return $section;
        });
    }

    public function delete(CourseOffering $offering, CourseSection $section, User $actor): void
    {
        DB::transaction(function () use ($offering, $section, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $section = $offering->sections()->lockForUpdate()->findOrFail($section->id);

            if ($section->materials()->exists()
                || $section->assignments()->exists()
                || $section->quizzes()->exists()) {
                throw ValidationException::withMessages([
                    'section' => 'Bagian masih memiliki materi, tugas, atau kuis. Hapus atau pindahkan seluruh konten terlebih dahulu.',
                ]);
            }

            $old = $this->snapshot($section);
            $section->delete();
            $this->audit->log('course_section.deleted', 'learning', $section, $old, null, $actor->id);
        });
    }

    /** @param array<int, string> $orderedIds */
    public function reorder(CourseOffering $offering, array $orderedIds, User $actor): void
    {
        DB::transaction(function () use ($offering, $orderedIds, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $sections = $offering->sections()->lockForUpdate()->get(['id', 'position']);
            $currentIds = $sections->pluck('id')->all();

            if (count($orderedIds) !== count(array_unique($orderedIds))
                || count($orderedIds) !== count($currentIds)
                || array_diff($orderedIds, $currentIds) !== []
                || array_diff($currentIds, $orderedIds) !== []) {
                throw ValidationException::withMessages([
                    'ordered_ids' => 'Urutan harus memuat setiap bagian aktif kelas ini tepat satu kali.',
                ]);
            }

            $old = $sections->sortBy('position')->pluck('id')->values()->all();

            foreach ($orderedIds as $position => $id) {
                $offering->sections()->whereKey($id)->update(['position' => $position + 1]);
            }

            $this->audit->log(
                'course_section.reordered',
                'learning',
                $offering,
                ['ordered_ids' => $old],
                ['ordered_ids' => $orderedIds],
                $actor->id,
            );
        });
    }

    private function snapshot(CourseSection $section): array
    {
        return Arr::only($section->getAttributes(), self::FIELDS);
    }
}
