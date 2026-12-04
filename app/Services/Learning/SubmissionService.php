<?php

namespace App\Services\Learning;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\MediaFile;
use App\Models\Student;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmissionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    /**
     * @return array{assignment: Assignment, submission: AssignmentSubmission|null}
     */
    public function detailForStudent(Assignment $assignment, User $student): array
    {
        $studentProfile = $this->studentProfile($student);
        $assignment = $this->viewableAssignment($assignment, $studentProfile->id);
        $submission = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->where('student_id', $studentProfile->id)
            ->with(['attempts.attachments.mediaFile'])
            ->first();
        $offering = $assignment->section->courseOffering;
        $enrollmentStatus = DB::table('enrollments')
            ->where('course_offering_id', $offering->id)
            ->where('student_id', $studentProfile->id)
            ->value('status');
        $attemptsUsed = (int) ($submission?->attempts->max('attempt_number') ?? 0);
        $now = CarbonImmutable::now('UTC');
        $canSubmit = $assignment->status === 'published'
            && $offering->status === 'active'
            && $enrollmentStatus === 'active'
            && $attemptsUsed < $assignment->max_attempts
            && ($assignment->open_at === null || ! $now->lessThan($assignment->open_at))
            && ($assignment->close_at === null || ! $now->greaterThan($assignment->close_at))
            && ($assignment->allow_late_submission
                || $assignment->due_at === null
                || ! $now->greaterThan($assignment->due_at));

        return [
            'assignment' => $assignment,
            'submission' => $submission,
            'attempts_used' => $attemptsUsed,
            'attempts_remaining' => max(0, $assignment->max_attempts - $attemptsUsed),
            'can_submit' => $canSubmit,
        ];
    }

    /**
     * @param  array{text?: string|null, files?: array<int, UploadedFile>, idempotency_key: string}  $data
     */
    public function submit(Assignment $assignment, array $data, User $student): SubmissionAttempt
    {
        $studentProfile = $this->studentProfile($student);
        $idempotencyKey = $data['idempotency_key'] ?? null;
        if (! is_string($idempotencyKey) || ! Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Kunci permintaan pengumpulan tidak valid.',
            ]);
        }
        $viewableAssignment = $this->viewableAssignment($assignment, $studentProfile->id);
        $previousAttempt = SubmissionAttempt::query()
            ->where('idempotency_key', $idempotencyKey)
            ->whereHas('assignmentSubmission', fn (Builder $submissions) => $submissions
                ->where('assignment_id', $viewableAssignment->id)
                ->where('student_id', $studentProfile->id))
            ->with('attachments.mediaFile')
            ->first();

        if ($previousAttempt !== null) {
            return $previousAttempt;
        }

        $assignment = $this->submittableAssignment($assignment, $studentProfile->id);
        $files = $this->files($data);
        $text = $this->normalizeText($data['text'] ?? null);
        $this->validatePayload($assignment, $text, $files);
        $this->validateWindow($assignment, CarbonImmutable::now('UTC'));

        $uploaded = collect();
        $duplicate = false;

        try {
            foreach ($files as $file) {
                $uploaded->push($this->mediaStorage->store($file, 'submission', $student));
            }

            $attempt = DB::transaction(function () use (
                $assignment,
                $studentProfile,
                $student,
                $text,
                $idempotencyKey,
                $uploaded,
                &$duplicate,
            ) {
                $sectionId = Assignment::query()->whereKey($assignment->id)->value('course_section_id');
                $offeringId = CourseSection::query()->whereKey($sectionId)->value('course_offering_id');
                $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offeringId);
                $lockedAssignment = Assignment::query()->lockForUpdate()->findOrFail($assignment->id);
                $section = $offering->sections()->lockForUpdate()->findOrFail($lockedAssignment->course_section_id);

                if ($section->course_offering_id !== $offering->id) {
                    abort(404);
                }

                $enrollment = $offering->enrollments()
                    ->where('student_id', $studentProfile->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $submission = AssignmentSubmission::query()
                    ->where('assignment_id', $lockedAssignment->id)
                    ->where('student_id', $studentProfile->id)
                    ->lockForUpdate()
                    ->first();

                if ($submission !== null) {
                    $existingAttempt = $submission->attempts()
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existingAttempt !== null) {
                        $duplicate = true;

                        return $existingAttempt->load('attachments.mediaFile');
                    }
                }

                if ($offering->status !== 'active' || $enrollment->status !== 'active') {
                    throw ValidationException::withMessages([
                        'submission' => 'Pengumpulan hanya dapat dilakukan pada kelas aktif dengan enrollment aktif.',
                    ]);
                }

                if ($lockedAssignment->status !== 'published' || ! $section->is_published) {
                    abort(404);
                }

                $now = CarbonImmutable::now('UTC');
                $this->validateWindow($lockedAssignment, $now);
                $this->validatePayload($lockedAssignment, $text, $uploaded);

                $highestAttempt = $submission?->attempts()->max('attempt_number') ?? 0;
                if ((int) $highestAttempt >= $lockedAssignment->max_attempts) {
                    throw ValidationException::withMessages([
                        'submission' => 'Batas jumlah percobaan untuk tugas ini sudah tercapai.',
                    ]);
                }

                if ($submission === null) {
                    $submission = AssignmentSubmission::query()->create([
                        'assignment_id' => $lockedAssignment->id,
                        'student_id' => $studentProfile->id,
                        'status' => 'submitted',
                        'submitted_at' => $now,
                    ]);
                } else {
                    $submission->update([
                        'status' => 'submitted',
                        'submitted_at' => $now,
                    ]);
                }

                $attemptNumber = (int) $highestAttempt + 1;
                $isLate = $lockedAssignment->due_at !== null && $now->greaterThan($lockedAssignment->due_at);
                $attempt = $submission->attempts()->create([
                    'attempt_number' => $attemptNumber,
                    'submission_text' => $text,
                    'submitted_at' => $now,
                    'is_late' => $isLate,
                    'idempotency_key' => $idempotencyKey,
                    'created_at' => $now,
                ]);

                foreach ($uploaded as $media) {
                    $attempt->attachments()->create([
                        'media_file_id' => $media->id,
                        'created_at' => $now,
                    ]);
                }

                $this->audit->log(
                    'submission.submitted',
                    'academic',
                    $attempt,
                    null,
                    [
                        'assignment_id' => $lockedAssignment->id,
                        'attempt_number' => $attemptNumber,
                        'is_late' => $isLate,
                    ],
                    $student->id,
                );

                return $attempt->load('attachments.mediaFile');
            });
        } catch (Throwable $exception) {
            try {
                $this->cleanupUnattached($uploaded, $student);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }

        if ($duplicate) {
            try {
                $this->cleanupUnattached($uploaded, $student);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }
        }

        return $attempt;
    }

    private function studentProfile(User $student): Student
    {
        if (! $student->hasRole('mahasiswa') || $student->student === null) {
            throw new AuthorizationException('Fitur ini hanya tersedia untuk mahasiswa.');
        }

        return $student->student;
    }

    private function viewableAssignment(Assignment $assignment, string $studentId): Assignment
    {
        return Assignment::query()
            ->whereKey($assignment->id)
            ->whereIn('status', ['published', 'closed'])
            ->whereHas('section', fn (Builder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (Builder $offerings) => $offerings
                    ->whereIn('status', ['active', 'completed'])
                    ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->where('student_id', $studentId)
                        ->whereIn('status', ['active', 'completed']))))
            ->with(['section.courseOffering.course', 'section.courseOffering.semester', 'attachments.mediaFile'])
            ->firstOrFail();
    }

    private function submittableAssignment(Assignment $assignment, string $studentId): Assignment
    {
        $assignment = Assignment::query()
            ->whereKey($assignment->id)
            ->where('status', 'published')
            ->whereHas('section', fn (Builder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (Builder $offerings) => $offerings
                    ->where('status', 'active')
                    ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                        ->where('student_id', $studentId)
                        ->where('status', 'active'))))
            ->firstOrFail();

        return $assignment;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function validatePayload(Assignment $assignment, ?string $text, array|Collection $files): void
    {
        $fileCount = count($files);
        $hasText = $text !== null && trim($text) !== '';
        $hasFiles = $fileCount > 0;

        if ($fileCount > (int) config('lms.purposes.submission.max_attachments', 5)) {
            throw ValidationException::withMessages([
                'files' => 'Maksimal 5 berkas dapat diunggah untuk satu percobaan.',
            ]);
        }

        if ($text !== null && mb_strlen($text) > 100000) {
            throw ValidationException::withMessages(['text' => 'Jawaban teks maksimal 100.000 karakter.']);
        }

        if ($assignment->submission_type === 'file' && (! $hasFiles || $hasText)) {
            throw ValidationException::withMessages([
                'files' => $hasFiles
                    ? 'Tugas ini hanya menerima berkas, bukan jawaban teks.'
                    : 'Unggah minimal satu berkas untuk tugas ini.',
            ]);
        }

        if ($assignment->submission_type === 'text' && (! $hasText || $hasFiles)) {
            throw ValidationException::withMessages([
                'text' => $hasFiles
                    ? 'Tugas ini hanya menerima jawaban teks, bukan berkas.'
                    : 'Isi jawaban teks untuk tugas ini.',
            ]);
        }

        if ($assignment->submission_type === 'both' && ! $hasText && ! $hasFiles) {
            throw ValidationException::withMessages([
                'text' => 'Isi jawaban teks atau lampirkan minimal satu berkas.',
            ]);
        }
    }

    private function validateWindow(Assignment $assignment, CarbonImmutable $now): void
    {
        if ($assignment->open_at !== null && $now->lessThan($assignment->open_at)) {
            throw ValidationException::withMessages(['submission' => 'Tugas ini belum dibuka.']);
        }

        if ($assignment->close_at !== null && $now->greaterThan($assignment->close_at)) {
            throw ValidationException::withMessages(['submission' => 'Batas akhir pengumpulan tugas telah lewat.']);
        }

        if (! $assignment->allow_late_submission
            && $assignment->due_at !== null
            && $now->greaterThan($assignment->due_at)) {
            throw ValidationException::withMessages(['submission' => 'Tenggat pengumpulan tugas telah lewat.']);
        }
    }

    private function normalizeText(mixed $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = (string) $text;

        return trim($text) === '' ? null : $text;
    }

    /** @param array<string, mixed> $data
     * @return array<int, UploadedFile>
     */
    private function files(array $data): array
    {
        $files = $data['files'] ?? [];
        if (! is_array($files)) {
            throw ValidationException::withMessages(['files' => 'Lampiran jawaban harus berupa daftar berkas.']);
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                throw ValidationException::withMessages(['files' => 'Lampiran harus berupa berkas yang valid.']);
            }
        }

        return array_values($files);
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
}
