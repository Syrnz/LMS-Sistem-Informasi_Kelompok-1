<?php

namespace App\Services\Learning;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\MediaFile;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class AssignmentService
{
    private const FIELDS = [
        'course_section_id',
        'title',
        'description',
        'max_score',
        'due_at',
        'close_at',
        'allow_late_submission',
        'max_attempts',
        'submission_type',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    /**
     * @param  array<string, int|string|null>  $filters
     * @return LengthAwarePaginator<int, Assignment>
     */
    public function paginateForOffering(
        CourseOffering $offering,
        array $filters,
        User $viewer,
        int $perPage = 20,
        string $pageName = 'page',
        bool $studentPreview = false,
    ): LengthAwarePaginator {
        if ($studentPreview) {
            Gate::forUser($viewer)->authorize('viewContent', $offering);
        } else {
            Gate::forUser($viewer)->authorize('viewAssignments', $offering);
        }

        $studentView = $studentPreview || $viewer->hasRole('mahasiswa');
        $query = $offering->assignments()
            ->whereHas('section')
            ->with(['section.courseOffering.course', 'attachments.mediaFile'])
            ->withCount('submissions as submission_count')
            ->when($studentView, fn (Builder $assignments) => $assignments
                ->where('assignments.status', 'published')
                ->whereHas('section', fn (Builder $sections) => $sections->where('is_published', true)))
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')
            ->orderBy('created_at')
            ->orderBy('id');

        if (! $studentView) {
            $query->withCount([
                'submissions as submitted_count' => fn (Builder $submissions) => $submissions
                    ->whereIn('status', ['submitted', 'graded']),
                'submissions as pending_grading_count' => fn (Builder $submissions) => $submissions
                    ->where('status', 'submitted'),
            ]);
        }

        if (! $studentPreview && $viewer->hasRole('mahasiswa')) {
            $query->with([
                'submissions' => fn ($submissions) => $submissions
                    ->where('student_id', $viewer->student->id)
                    ->with('attempts'),
            ]);
        }

        $page = $query->paginate(
            min(100, max(1, $perPage)),
            ['assignments.*'],
            $pageName,
            max(1, (int) ($filters[$pageName] ?? 1)),
        )->withQueryString();

        if (! $studentPreview && $viewer->hasRole('mahasiswa')) {
            $page->getCollection()->each(fn (Assignment $assignment) => $this->setStudentState($assignment));
        }

        if (! $studentView) {
            $enrolledCount = $offering->enrollments()->where('status', 'active')->count();
            $page->getCollection()->each(fn (Assignment $assignment) => $assignment->setAttribute('enrolled_count', $enrolledCount));
        }

        return $page;
    }

    /**
     * @param  array{page?: int|string|null, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Assignment>
     */
    public function paginateForStudent(array $filters, User $student, int $perPage = 20): LengthAwarePaginator
    {
        if (! $student->hasRole('mahasiswa') || $student->student === null) {
            throw new AuthorizationException('Halaman tugas ini hanya tersedia untuk mahasiswa.');
        }

        $query = Assignment::query()
            ->where('status', 'published')
            ->whereHas('section', fn (Builder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (Builder $offerings) => $offerings
                    ->whereIn('status', ['active', 'completed'])
                    ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->where('student_id', $student->student->id)
                        ->whereIn('status', ['active', 'completed']))))
            ->with([
                'section.courseOffering.course',
                'section.courseOffering.semester.academicYear',
                'attachments.mediaFile',
                'submissions' => fn ($submissions) => $submissions
                    ->where('student_id', $student->student->id)
                    ->with('attempts'),
            ])
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')
            ->orderBy('created_at')
            ->orderBy('id');

        $page = $query->paginate(
            min(100, max(1, $perPage)),
            ['assignments.*'],
            'page',
            max(1, (int) ($filters['page'] ?? 1)),
        )->withQueryString();

        $page->getCollection()->each(fn (Assignment $assignment) => $this->setStudentState($assignment));

        return $page;
    }

    /**
     * @param  array{page?: int|string|null, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Assignment>
     */
    public function paginateNeedingGrading(array $filters, User $lecturer, int $perPage = 20): LengthAwarePaginator
    {
        if (! $lecturer->hasRole('dosen') || $lecturer->lecturer === null) {
            throw new AuthorizationException('Daftar ini hanya tersedia untuk dosen.');
        }

        return Assignment::query()
            ->whereHas('section.courseOffering.offeringLecturers', fn (Builder $assignments) => $assignments
                ->where('lecturer_id', $lecturer->lecturer->id)
                ->whereIn('teaching_role', ['coordinator', 'lecturer']))
            ->whereHas('submissions', fn (Builder $submissions) => $submissions->where('status', 'submitted'))
            ->with(['section.courseOffering.course', 'section.courseOffering.semester.academicYear'])
            ->withCount([
                'submissions as pending_grading_count' => fn (Builder $submissions) => $submissions
                    ->where('status', 'submitted'),
            ])
            ->orderBy('due_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(
                min(100, max(1, $perPage)),
                ['assignments.*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();
    }

    public function findForViewer(Assignment $assignment, User $viewer): Assignment
    {
        $assignment = Assignment::query()
            ->whereHas('section')
            ->with(['section.courseOffering.course', 'section.courseOffering.semester', 'attachments.mediaFile'])
            ->findOrFail($assignment->id);
        $offering = $assignment->section->courseOffering;

        Gate::forUser($viewer)->authorize('viewAssignments', $offering);

        if ($viewer->hasRole('mahasiswa')
            && ($assignment->status !== 'published' || ! $assignment->section->is_published)) {
            abort(404);
        }

        if ($viewer->hasRole('mahasiswa') && $viewer->student !== null) {
            $assignment->load(['submissions' => fn ($submissions) => $submissions
                ->where('student_id', $viewer->student->id)
                ->with('attempts')]);
            $this->setStudentState($assignment);
        } else {
            $assignment->loadCount([
                'submissions as submitted_count' => fn (Builder $submissions) => $submissions
                    ->whereIn('status', ['submitted', 'graded']),
                'submissions as pending_grading_count' => fn (Builder $submissions) => $submissions
                    ->where('status', 'submitted'),
            ]);
            $assignment->setAttribute(
                'enrolled_count',
                $offering->enrollments()->where('status', 'active')->count(),
            );
        }

        return $assignment;
    }

    /** @param array<string, mixed> $data */
    public function create(CourseOffering $offering, array $data, User $actor): Assignment
    {
        Gate::forUser($actor)->authorize('manageAssignments', $offering);
        $files = $this->files($data);
        $uploaded = $this->storeFiles($files, $actor);

        try {
            $assignment = DB::transaction(function () use ($offering, $data, $actor, $uploaded) {
                $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
                Gate::forUser($actor)->authorize('manageAssignments', $offering);
                $section = $offering->sections()->lockForUpdate()->findOrFail($data['course_section_id']);
                $values = $this->normalizedValues($data);
                $this->validateValues($values);
                $this->assertAttachmentLimit(count($uploaded));

                $assignment = $section->assignments()->create($values + [
                    'open_at' => null,
                    'allow_late_submission' => $values['allow_late_submission'] ?? true,
                    'status' => 'draft',
                    'created_by' => $actor->id,
                ]);
                $this->attachMedia($assignment, $uploaded);
                $this->audit->log('assignment.created', 'academic', $assignment, null, $this->snapshot($assignment), $actor->id);

                return $assignment;
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $this->loadForManager($assignment);
    }

    /** @param array<string, mixed> $data */
    public function update(Assignment $assignment, array $data, User $actor): Assignment
    {
        $offering = $this->offeringForAssignment($assignment);
        Gate::forUser($actor)->authorize('manageAssignments', $offering);
        $files = $this->files($data);
        $uploaded = $this->storeFiles($files, $actor);
        $removed = collect();

        try {
            $assignment = DB::transaction(function () use ($assignment, $data, $actor, $uploaded, &$removed) {
                [$offering, $assignment] = $this->lockManagedAssignment($assignment, $actor);
                $existingIds = $assignment->attachments()->pluck('media_file_id')->all();
                $keepIds = array_key_exists('keep_attachment_ids', $data)
                    ? array_values($data['keep_attachment_ids'] ?? [])
                    : $existingIds;

                $this->assertKeepAttachmentsBelongToAssignment($existingIds, $keepIds);
                $this->assertAttachmentLimit(count($keepIds) + count($uploaded));

                $incoming = Arr::only($data, self::FIELDS);
                $merged = array_replace($this->snapshot($assignment), $incoming);
                $merged['course_section_id'] = $incoming['course_section_id'] ?? $assignment->course_section_id;
                $section = $offering->sections()->lockForUpdate()->findOrFail($merged['course_section_id']);
                $this->validateValues($this->normalizedValues($merged, $assignment), $assignment);

                $hasSubmissions = $assignment->submissions()->exists();
                $this->assertLockedFields($assignment, $merged, $hasSubmissions);
                $this->assertAttemptLimit($assignment, (int) $merged['max_attempts']);

                $old = $this->snapshot($assignment);
                $changes = Arr::only($incoming, self::FIELDS);
                foreach (['due_at', 'close_at'] as $dateField) {
                    if (array_key_exists($dateField, $changes)) {
                        $changes[$dateField] = $this->toUtc($changes[$dateField]);
                    }
                }

                $assignment->fill($changes)->save();
                $removed = $assignment->attachments()
                    ->whereNotIn('media_file_id', $keepIds)
                    ->with('mediaFile')
                    ->get()
                    ->pluck('mediaFile')
                    ->filter();
                $assignment->attachments()->whereNotIn('media_file_id', $keepIds)->delete();
                $this->attachMedia($assignment, $uploaded);
                $this->audit->log(
                    'assignment.updated',
                    'academic',
                    $assignment,
                    $old,
                    $this->snapshot($assignment->refresh()),
                    $actor->id,
                );

                return $assignment;
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        $this->cleanupUnattached($removed, $actor);

        return $this->loadForManager($assignment);
    }

    public function publish(Assignment $assignment, User $actor): Assignment
    {
        return $this->changeStatus($assignment, $actor, 'published');
    }

    public function unpublish(Assignment $assignment, User $actor): Assignment
    {
        $offering = $this->offeringForAssignment($assignment);
        Gate::forUser($actor)->authorize('manageAssignments', $offering);

        return DB::transaction(function () use ($assignment, $actor) {
            [, $assignment] = $this->lockManagedAssignment($assignment, $actor);
            $targetStatus = $assignment->submissions()->exists() ? 'closed' : 'draft';

            if ($assignment->status === $targetStatus) {
                return $this->loadForManager($assignment);
            }

            $old = $this->snapshot($assignment);
            $assignment->update(['status' => $targetStatus]);
            $action = $targetStatus === 'closed' ? 'assignment.closed' : 'assignment.unpublished';
            $this->audit->log($action, 'academic', $assignment, $old, $this->snapshot($assignment->refresh()), $actor->id);

            return $this->loadForManager($assignment);
        });
    }

    /**
     * Returns null when the assignment was deleted; otherwise returns the closed assignment preserving submissions.
     */
    public function delete(Assignment $assignment, User $actor): ?Assignment
    {
        $offering = $this->offeringForAssignment($assignment);
        Gate::forUser($actor)->authorize('manageAssignments', $offering);
        $removed = collect();

        $result = DB::transaction(function () use ($assignment, $actor, &$removed) {
            [, $assignment] = $this->lockManagedAssignment($assignment, $actor);

            if ($assignment->submissions()->exists()) {
                $old = $this->snapshot($assignment);
                $assignment->update(['status' => 'closed']);
                $this->audit->log(
                    'assignment.closed',
                    'academic',
                    $assignment,
                    $old,
                    $this->snapshot($assignment->refresh()),
                    $actor->id,
                );

                return $assignment;
            }

            if (DB::table('assessment_items')->where('assignment_id', $assignment->id)->exists()) {
                throw ValidationException::withMessages([
                    'assignment' => 'Tugas ini menjadi sumber komponen penilaian. Hapus komponennya terlebih dahulu.',
                ]);
            }

            $old = $this->snapshot($assignment);
            $removed = $assignment->attachments()->with('mediaFile')->get()->pluck('mediaFile')->filter();
            $assignment->attachments()->delete();
            $assignment->delete();
            $this->audit->log('assignment.deleted', 'academic', $assignment, $old, null, $actor->id);

            return null;
        });

        $this->cleanupUnattached($removed, $actor);

        return $result instanceof Assignment ? $this->loadForManager($result) : null;
    }

    private function changeStatus(Assignment $assignment, User $actor, string $status): Assignment
    {
        $offering = $this->offeringForAssignment($assignment);
        Gate::forUser($actor)->authorize('manageAssignments', $offering);

        return DB::transaction(function () use ($assignment, $actor, $status) {
            [$offering, $assignment] = $this->lockManagedAssignment($assignment, $actor);

            if ($status === 'published') {
                $section = $offering->sections()->findOrFail($assignment->course_section_id);
                if (! $section->is_published) {
                    throw ValidationException::withMessages([
                        'course_section_id' => 'Terbitkan bagian kelas terlebih dahulu sebelum menerbitkan tugas.',
                    ]);
                }
            }

            if ($assignment->status === $status) {
                return $this->loadForManager($assignment);
            }

            $old = $this->snapshot($assignment);
            $assignment->update(['status' => $status]);
            $action = $status === 'published' ? 'assignment.published' : 'assignment.unpublished';
            $this->audit->log($action, 'academic', $assignment, $old, $this->snapshot($assignment->refresh()), $actor->id);

            return $this->loadForManager($assignment);
        });
    }

    /** @return array{0: CourseOffering, 1: Assignment} */
    private function lockManagedAssignment(Assignment $assignment, User $actor): array
    {
        $sectionId = Assignment::query()->whereKey($assignment->id)->value('course_section_id');
        $offeringId = CourseSection::query()->whereKey($sectionId)->value('course_offering_id');
        $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offeringId);
        Gate::forUser($actor)->authorize('manageAssignments', $offering);
        $assignment = $offering->assignments()->lockForUpdate()->findOrFail($assignment->id);

        return [$offering, $assignment];
    }

    private function offeringForAssignment(Assignment $assignment): CourseOffering
    {
        $sectionId = Assignment::query()->whereKey($assignment->id)->value('course_section_id');
        $offeringId = CourseSection::query()->whereKey($sectionId)->value('course_offering_id');

        return CourseOffering::query()->findOrFail($offeringId);
    }

    private function assertLockedFields(Assignment $assignment, array $merged, bool $hasSubmissions): void
    {
        if (! $hasSubmissions) {
            return;
        }

        foreach (['max_score', 'submission_type', 'course_section_id'] as $field) {
            $changed = $field === 'max_score'
                ? (int) round((float) ($merged[$field] ?? 0) * 100) !== (int) round((float) $assignment->max_score * 100)
                : (string) ($merged[$field] ?? '') !== (string) $assignment->getAttribute($field);

            if ($changed) {
                throw ValidationException::withMessages([
                    $field => 'Nilai maksimum, bentuk jawaban, dan bagian kelas terkunci setelah ada pengumpulan.',
                ]);
            }
        }
    }

    private function assertAttemptLimit(Assignment $assignment, int $maxAttempts): void
    {
        $highestAttempt = SubmissionAttempt::query()
            ->whereHas('assignmentSubmission', fn (Builder $submissions) => $submissions->where('assignment_id', $assignment->id))
            ->max('attempt_number');

        if ($maxAttempts < (int) $highestAttempt) {
            throw ValidationException::withMessages([
                'max_attempts' => 'Batas percobaan tidak boleh lebih rendah dari nomor percobaan yang sudah digunakan.',
            ]);
        }
    }

    /** @param array<int, string> $existingIds
     * @param  array<int, string>  $keepIds
     */
    private function assertKeepAttachmentsBelongToAssignment(array $existingIds, array $keepIds): void
    {
        if (count($keepIds) !== count(array_unique($keepIds)) || array_diff($keepIds, $existingIds) !== []) {
            throw ValidationException::withMessages([
                'keep_attachment_ids' => 'Lampiran yang dipertahankan harus unik dan milik tugas ini.',
            ]);
        }
    }

    private function assertAttachmentLimit(int $count): void
    {
        $maximum = (int) config('lms.purposes.submission.max_attachments', 5);
        if ($count > $maximum) {
            throw ValidationException::withMessages([
                'attachments' => "Maksimal {$maximum} lampiran dapat disimpan pada satu tugas.",
            ]);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizedValues(array $data, ?Assignment $assignment = null): array
    {
        $values = Arr::only($data, self::FIELDS);
        $dueAt = array_key_exists('due_at', $values) ? $values['due_at'] : $assignment?->due_at;
        $closeAt = array_key_exists('close_at', $values) ? $values['close_at'] : $assignment?->close_at;
        $values['due_at'] = $this->toUtc($dueAt);
        $values['close_at'] = $this->toUtc($closeAt);

        return $values;
    }

    /** @param array<string, mixed> $values */
    private function validateValues(array $values, ?Assignment $assignment = null): void
    {
        $score = (float) ($values['max_score'] ?? 0);
        $attempts = (int) ($values['max_attempts'] ?? 0);
        $maximumAttempts = max(1, (int) config('lms.assignments.max_attempts', 10));

        if (! is_finite($score) || $score <= 0 || $score > 9999.99) {
            throw ValidationException::withMessages(['max_score' => 'Nilai maksimum harus lebih besar dari 0 dan tidak melebihi 9999,99.']);
        }

        if ($attempts < 1 || $attempts > $maximumAttempts || $attempts > 32767) {
            throw ValidationException::withMessages([
                'max_attempts' => "Jumlah percobaan harus antara 1 dan {$maximumAttempts}.",
            ]);
        }

        if (! in_array($values['submission_type'] ?? null, Assignment::SUBMISSION_TYPES, true)) {
            throw ValidationException::withMessages(['submission_type' => 'Bentuk jawaban tidak valid.']);
        }

        $dueAt = $this->toUtc($values['due_at'] ?? null);
        $closeAt = $this->toUtc($values['close_at'] ?? null);
        $openAt = $assignment?->open_at;

        if ($openAt && $dueAt && $dueAt->lessThanOrEqualTo($openAt)) {
            throw ValidationException::withMessages(['due_at' => 'Tenggat harus setelah waktu buka tugas.']);
        }

        if ($closeAt && ($dueAt === null || $closeAt->lessThanOrEqualTo($dueAt))) {
            throw ValidationException::withMessages(['close_at' => 'Batas akhir mutlak harus setelah tenggat.']);
        }
    }

    private function toUtc(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof CarbonInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse((string) $value, 'Asia/Jakarta');

        return $date->utc();
    }

    /** @param array<string, mixed> $data
     * @return array<int, UploadedFile>
     */
    private function files(array $data): array
    {
        return array_values(array_filter(
            $data['attachments'] ?? [],
            fn ($file) => $file instanceof UploadedFile,
        ));
    }

    /** @param array<int, UploadedFile> $files
     * @return Collection<int, MediaFile>
     */
    private function storeFiles(array $files, User $actor): Collection
    {
        $uploaded = collect();

        try {
            foreach ($files as $file) {
                $uploaded->push($this->mediaStorage->store($file, 'submission', $actor));
            }
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $uploaded;
    }

    /** @param iterable<MediaFile> $mediaFiles */
    private function attachMedia(Assignment $assignment, iterable $mediaFiles): void
    {
        foreach ($mediaFiles as $media) {
            $assignment->attachments()->create([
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

    private function loadForManager(Assignment $assignment): Assignment
    {
        return $assignment->load(['section.courseOffering.course', 'creator', 'attachments.mediaFile']);
    }

    private function setStudentState(Assignment $assignment): void
    {
        /** @var AssignmentSubmission|null $submission */
        $submission = $assignment->submissions->first();
        $latestAttempt = $submission?->attempts->first();
        $status = match (true) {
            $submission === null || $submission->status === 'not_submitted' => 'belum_dikumpulkan',
            $submission->status === 'graded' => 'dinilai',
            $latestAttempt?->is_late === true => 'terlambat',
            default => 'dikumpulkan',
        };

        $assignment->setRelation('studentSubmission', $submission);
        $assignment->setAttribute('student_status', $status);
        $assignment->setAttribute('latest_attempt_number', $latestAttempt?->attempt_number);
        $assignment->setAttribute('latest_submitted_at', $latestAttempt?->submitted_at ?? $submission?->submitted_at);
        $assignment->setAttribute('latest_attempt_is_late', $latestAttempt?->is_late ?? false);
    }

    private function snapshot(Assignment $assignment): array
    {
        return [
            'course_section_id' => $assignment->course_section_id,
            'title' => $assignment->title,
            'description' => $assignment->description,
            'max_score' => $assignment->max_score,
            'open_at' => $assignment->open_at?->toISOString(),
            'due_at' => $assignment->due_at?->toISOString(),
            'close_at' => $assignment->close_at?->toISOString(),
            'allow_late_submission' => $assignment->allow_late_submission,
            'max_attempts' => $assignment->max_attempts,
            'submission_type' => $assignment->submission_type,
            'status' => $assignment->status,
        ];
    }
}
