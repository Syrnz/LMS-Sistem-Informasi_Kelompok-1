<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\AnnouncementCategory;
use App\Models\CourseOffering;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AnnouncementService
{
    private const FIELDS = [
        'category_id',
        'course_offering_id',
        'title',
        'content',
        'scope',
        'status',
        'is_pinned',
        'expires_at',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function publishedFor(User $viewer, int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->publishedQuery();

        if (! $viewer->hasRole('super_admin')) {
            $query->where(function (Builder $scope) use ($viewer) {
                $scope->where('scope', 'program');
                $this->addVisibleCourseAnnouncements($scope, $viewer);
            });
        }

        return $query
            ->with(['category', 'courseOffering.course', 'coverMedia', 'attachments.mediaFile'])
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function paginateForManager(User $actor, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->managerQuery($actor)
            ->with(['category', 'courseOffering.course', 'attachments.mediaFile'])
            ->when(! empty($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['scope']), fn (Builder $query) => $query->where('scope', $filters['scope']))
            ->when(! empty($filters['q']), function (Builder $query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->whereRaw('lower(title) like ?', [$term]);
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return array{categories: Collection<int, AnnouncementCategory>, courseOfferings: Collection<int, CourseOffering>} */
    public function formOptions(User $actor): array
    {
        $programIds = $actor->managedStudyProgramIds();

        return [
            'categories' => AnnouncementCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'courseOfferings' => CourseOffering::query()
                ->with(['course', 'semester'])
                ->when(! $actor->hasRole('super_admin'), fn (Builder $query) => $query
                    ->whereHas('course', fn (Builder $course) => $course->whereIn('study_program_id', $programIds)))
                ->orderByDesc('created_at')
                ->get(),
        ];
    }

    public function findForManager(Announcement $announcement, User $actor): Announcement
    {
        return $this->managerQuery($actor)
            ->whereKey($announcement->id)
            ->with(['category', 'courseOffering.course', 'coverMedia', 'attachments.mediaFile'])
            ->firstOrFail();
    }

    public function create(array $data, User $actor): Announcement
    {
        $this->assertManagerCanAccessCourse(
            $data['scope'],
            $data['course_offering_id'] ?? null,
            $actor,
        );
        $this->assertAttachmentCount(count($data['attachments'] ?? []), 0);
        $uploaded = collect();

        try {
            $cover = $this->storeFile($data['cover'] ?? null, 'announcement', $actor);
            if ($cover !== null) {
                $uploaded->push($cover);
            }
            $attachments = $this->storeAttachments($data['attachments'] ?? [], $actor, $uploaded);

            return DB::transaction(function () use ($data, $actor, $cover, $attachments) {
                $attributes = Arr::only($data, self::FIELDS);
                $attributes['course_offering_id'] = $data['scope'] === 'course' ? $data['course_offering_id'] : null;
                $attributes['is_pinned'] = $data['is_pinned'] ?? false;
                $attributes['expires_at'] = $this->toUtc($data['expires_at'] ?? null);
                $attributes['published_at'] = ($data['status'] ?? 'draft') === 'published' ? now('UTC') : null;
                $attributes['cover_media_file_id'] = $cover?->id;
                $attributes['event_id'] = null;
                $attributes['created_by'] = $actor->id;
                $attributes['updated_by'] = null;

                $announcement = Announcement::query()->create($attributes);
                $this->attachMedia($announcement, $attachments);
                $this->audit->log(
                    'announcement.created',
                    'academic',
                    $announcement,
                    null,
                    $this->snapshot($announcement),
                    $actor->id,
                );

                return $announcement->load(['category', 'courseOffering.course', 'coverMedia', 'attachments.mediaFile']);
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }
    }

    public function update(Announcement $announcement, array $data, User $actor): Announcement
    {
        $announcement = $this->findForManager($announcement, $actor);
        $keepIds = array_key_exists('keep_attachment_ids', $data)
            ? array_values($data['keep_attachment_ids'] ?? [])
            : (filter_var($data['keep_attachment_ids_present'] ?? false, FILTER_VALIDATE_BOOLEAN)
                ? []
                : $announcement->attachments()->pluck('media_file_id')->all());
        $this->assertAttachmentsBelongToAnnouncement($announcement, $keepIds);
        $this->assertAttachmentCount(count($data['attachments'] ?? []), count($keepIds));
        $uploaded = collect();
        $oldMedia = collect();

        try {
            $cover = $this->storeFile($data['cover'] ?? null, 'announcement', $actor);
            if ($cover !== null) {
                $uploaded->push($cover);
            }
            $attachments = $this->storeAttachments($data['attachments'] ?? [], $actor, $uploaded);

            $announcement = DB::transaction(function () use (
                $announcement,
                $data,
                $actor,
                $keepIds,
                $cover,
                $attachments,
                $oldMedia,
            ) {
                $announcement = Announcement::query()
                    ->whereKey($announcement->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $old = $this->snapshot($announcement);
                $this->assertManagerCanAccessCourse($data['scope'] ?? $announcement->scope, $data['course_offering_id'] ?? $announcement->course_offering_id, $actor);
                $this->assertAttachmentsBelongToAnnouncement($announcement, $keepIds);

                $existing = $announcement->attachments()->with('mediaFile')->get();
                $oldMedia->push(...$existing
                    ->whereNotIn('media_file_id', $keepIds)
                    ->pluck('mediaFile')
                    ->filter()
                    ->all());
                if ($cover !== null && $announcement->coverMedia !== null) {
                    $oldMedia->push($announcement->coverMedia);
                }

                $attributes = Arr::only($data, self::FIELDS);
                if (array_key_exists('scope', $data)) {
                    $attributes['course_offering_id'] = $data['scope'] === 'course'
                        ? ($data['course_offering_id'] ?? null)
                        : null;
                }
                if (array_key_exists('expires_at', $data)) {
                    $attributes['expires_at'] = $this->toUtc($data['expires_at']);
                }
                if (array_key_exists('status', $data)) {
                    $attributes['published_at'] = $data['status'] === 'published'
                        ? ($announcement->published_at ?? now('UTC'))
                        : null;
                }
                if ($cover !== null) {
                    $attributes['cover_media_file_id'] = $cover->id;
                }
                $attributes['updated_by'] = $actor->id;

                $announcement->fill($attributes)->save();

                if ($keepIds === []) {
                    $announcement->attachments()->delete();
                } else {
                    $announcement->attachments()->whereNotIn('media_file_id', $keepIds)->delete();
                }
                $this->attachMedia($announcement, $attachments);

                $this->audit->log(
                    'announcement.updated',
                    'academic',
                    $announcement,
                    $old,
                    $this->snapshot($announcement->refresh()),
                    $actor->id,
                );

                return $announcement->load(['category', 'courseOffering.course', 'coverMedia', 'attachments.mediaFile']);
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        $this->cleanupUnattached($oldMedia, $actor);

        return $announcement;
    }

    public function publish(Announcement $announcement, User $actor): Announcement
    {
        return DB::transaction(function () use ($announcement, $actor) {
            $announcement = $this->managerQuery($actor)
                ->whereKey($announcement->id)
                ->lockForUpdate()
                ->firstOrFail();
            $old = $this->snapshot($announcement);
            $announcement->update([
                'status' => 'published',
                'published_at' => $announcement->published_at ?? now('UTC'),
                'updated_by' => $actor->id,
            ]);
            $this->audit->log(
                'announcement.published',
                'academic',
                $announcement,
                $old,
                $this->snapshot($announcement->refresh()),
                $actor->id,
            );

            return $announcement;
        });
    }

    public function delete(Announcement $announcement, User $actor): void
    {
        DB::transaction(function () use ($announcement, $actor) {
            $announcement = $this->managerQuery($actor)
                ->whereKey($announcement->id)
                ->lockForUpdate()
                ->firstOrFail();
            $old = $this->snapshot($announcement);
            $announcement->delete();
            $this->audit->log('announcement.deleted', 'academic', $announcement, $old, null, $actor->id);
        });
    }

    private function publishedQuery(): Builder
    {
        $now = now('UTC');

        return Announcement::query()
            ->where('status', 'published')
            ->where(function (Builder $query) use ($now) {
                $query->whereNull('published_at')->orWhere('published_at', '<=', $now);
            })
            ->where(function (Builder $query) use ($now) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->where(function (Builder $query) {
                $query->whereNull('event_id')->orWhereHas('event');
            });
    }

    private function managerQuery(User $actor): Builder
    {
        if ($actor->hasRole('super_admin')) {
            return Announcement::query();
        }

        $programIds = $actor->managedStudyProgramIds();

        return Announcement::query()->where(function (Builder $query) use ($programIds) {
            $query->where('scope', 'program')
                ->orWhere(fn (Builder $course) => $course
                    ->where('scope', 'course')
                    ->whereHas('courseOffering.course', fn (Builder $program) => $program
                        ->whereIn('study_program_id', $programIds)));
        });
    }

    private function addVisibleCourseAnnouncements(Builder $query, User $viewer): void
    {
        if ($viewer->hasRole('mahasiswa') && $viewer->student !== null) {
            $studentId = $viewer->student->id;
            $query->orWhere(fn (Builder $course) => $course
                ->where('scope', 'course')
                ->whereHas('courseOffering', fn (Builder $offering) => $offering
                    ->where('status', 'active')
                    ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->where('student_id', $studentId)
                        ->where('status', 'active'))));
        }

        if ($viewer->hasRole('dosen') && $viewer->lecturer !== null) {
            $lecturerId = $viewer->lecturer->id;
            $query->orWhere(fn (Builder $course) => $course
                ->where('scope', 'course')
                ->whereHas('courseOffering.offeringLecturers', fn (Builder $lecturers) => $lecturers
                    ->where('lecturer_id', $lecturerId)
                    ->whereIn('teaching_role', ['coordinator', 'lecturer'])));
        }

        if ($viewer->can('manage announcements')) {
            $programIds = $viewer->managedStudyProgramIds();
            if ($programIds !== []) {
                $query->orWhere(fn (Builder $course) => $course
                    ->where('scope', 'course')
                    ->whereHas('courseOffering.course', fn (Builder $program) => $program
                        ->whereIn('study_program_id', $programIds)));
            }
        }
    }

    private function assertManagerCanAccessCourse(string $scope, ?string $courseOfferingId, User $actor): void
    {
        if ($scope === 'program' || $actor->hasRole('super_admin')) {
            return;
        }

        $programIds = $actor->managedStudyProgramIds();
        $isAllowed = $courseOfferingId !== null && CourseOffering::query()
            ->whereKey($courseOfferingId)
            ->whereHas('course', fn (Builder $course) => $course->whereIn('study_program_id', $programIds))
            ->exists();

        if (! $isAllowed) {
            throw ValidationException::withMessages([
                'course_offering_id' => 'Kelas harus berada dalam program studi yang Anda kelola.',
            ]);
        }
    }

    /** @param array<int, string> $mediaIds */
    private function assertAttachmentsBelongToAnnouncement(Announcement $announcement, array $mediaIds): void
    {
        $existing = $announcement->attachments()
            ->whereIn('media_file_id', $mediaIds)
            ->count();

        if ($existing !== count(array_unique($mediaIds))) {
            throw ValidationException::withMessages([
                'keep_attachment_ids' => 'Lampiran yang dipertahankan harus milik pengumuman ini.',
            ]);
        }
    }

    private function assertAttachmentCount(int $newCount, int $retainedCount): void
    {
        $maximum = (int) config('lms.purposes.announcement.max_attachments', 5);

        if ($newCount + $retainedCount > $maximum) {
            throw ValidationException::withMessages([
                'attachments' => "Maksimal {$maximum} lampiran dapat disimpan pada satu pengumuman.",
            ]);
        }
    }

    /** @param iterable<MediaFile> $mediaFiles */
    private function attachMedia(Announcement $announcement, iterable $mediaFiles): void
    {
        foreach ($mediaFiles as $media) {
            AnnouncementAttachment::query()->create([
                'announcement_id' => $announcement->id,
                'media_file_id' => $media->id,
                'created_at' => now(),
            ]);
        }
    }

    private function storeFile(mixed $file, string $purpose, User $actor): ?MediaFile
    {
        return $file instanceof UploadedFile
            ? $this->mediaStorage->store($file, $purpose, $actor)
            : null;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  \Illuminate\Support\Collection<int, MediaFile>  $uploaded
     * @return \Illuminate\Support\Collection<int, MediaFile>
     */
    private function storeAttachments(array $files, User $actor, \Illuminate\Support\Collection $uploaded): \Illuminate\Support\Collection
    {
        $attachments = collect();

        try {
            foreach ($files as $file) {
                if ($file instanceof UploadedFile) {
                    $media = $this->mediaStorage->store($file, 'announcement', $actor);
                    $uploaded->push($media);
                    $attachments->push($media);
                }
            }
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $attachments;
    }

    private function toUtc(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value, 'Asia/Jakarta')->utc() : null;
    }

    /** @param iterable<?MediaFile> $mediaFiles */
    private function cleanupUnattached(iterable $mediaFiles, User $actor): void
    {
        foreach ($mediaFiles as $media) {
            if ($media instanceof MediaFile && $media->exists && ! $this->mediaStorage->isAttached($media)) {
                $this->mediaStorage->delete($media, $actor);
            }
        }
    }

    private function snapshot(Announcement $announcement): array
    {
        return Arr::only($announcement->getAttributes(), [
            ...self::FIELDS,
            'event_id',
            'cover_media_file_id',
            'published_at',
            'created_by',
            'updated_by',
        ]) + [
            'attachment_ids' => $announcement->attachments()->pluck('media_file_id')->all(),
        ];
    }
}
