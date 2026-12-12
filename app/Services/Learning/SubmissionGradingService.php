<?php

namespace App\Services\Learning;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\NotificationService;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SubmissionGradingService
{
    private const MAX_BATCH = 200;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array{q?: string|null, status?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function listSubmissions(Assignment $assignment, array $filters, User $actor): LengthAwarePaginator
    {
        $assignment = $this->assignmentForViewer($assignment, $actor);
        $offering = $assignment->section->courseOffering;
        $latestSummary = DB::table('submission_attempts')
            ->select('assignment_submission_id')
            ->selectRaw('MAX(attempt_number) AS latest_attempt_number')
            ->selectRaw('COUNT(*) AS attempt_count')
            ->groupBy('assignment_submission_id');

        $query = DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->leftJoin('assignment_submissions as submissions', function (JoinClause $join) use ($assignment) {
                $join->on('submissions.student_id', '=', 'enrollments.student_id')
                    ->where('submissions.assignment_id', '=', $assignment->id);
            })
            ->leftJoinSub($latestSummary, 'attempt_summary', fn (JoinClause $join) => $join
                ->on('attempt_summary.assignment_submission_id', '=', 'submissions.id'))
            ->leftJoin('submission_attempts as latest_attempt', fn (JoinClause $join) => $join
                ->on('latest_attempt.assignment_submission_id', '=', 'submissions.id')
                ->on('latest_attempt.attempt_number', '=', 'attempt_summary.latest_attempt_number'))
            ->where('enrollments.course_offering_id', $offering->id)
            ->where(function ($participants) {
                $participants->whereIn('enrollments.status', ['active', 'completed'])
                    ->orWhere(function ($dropped) {
                        $dropped->where('enrollments.status', 'dropped')
                            ->whereNotNull('latest_attempt.id');
                    });
            })
            ->select([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
                'submissions.id as assignment_submission_id',
                'submissions.status as submission_status',
                'submissions.score',
                'submissions.feedback',
                'submissions.graded_at',
                'latest_attempt.id as latest_attempt_id',
                'latest_attempt.attempt_number',
                'attempt_summary.attempt_count',
                'latest_attempt.submission_text',
                'latest_attempt.submitted_at',
                'latest_attempt.is_late',
            ]);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn ($students) => $students
                ->whereRaw('lower(students.nim) like ?', [$like])
                ->orWhereRaw('lower(students.full_name) like ?', [$like]));
        }

        $status = $filters['status'] ?? null;
        if ($status === 'not_submitted') {
            $query->whereNull('latest_attempt.id');
        } elseif ($status === 'pending') {
            $query->where('submissions.status', 'submitted')
                ->whereNotNull('latest_attempt.id');
        } elseif ($status === 'late') {
            $query->where('submissions.status', '!=', 'graded')
                ->where('latest_attempt.is_late', true);
        } elseif ($status === 'graded') {
            $query->where('submissions.status', 'graded');
        }

        $rows = $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->orderBy('students.id')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? 20))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();

        $attemptIds = $rows->getCollection()->pluck('latest_attempt_id')->filter()->unique()->values();
        $attempts = $attemptIds->isEmpty()
            ? collect()
            : SubmissionAttempt::query()
                ->with('attachments.mediaFile')
                ->whereIn('id', $attemptIds)
                ->get()
                ->keyBy('id');

        $rows->setCollection($rows->getCollection()->map(function (object $row) use ($attempts): array {
            $status = $row->latest_attempt_id === null
                ? 'not_submitted'
                : ($row->submission_status === 'graded'
                    ? 'graded'
                    : ((bool) $row->is_late ? 'late' : 'submitted'));

            return [
                'assignment_submission_id' => $row->assignment_submission_id,
                'student_id' => $row->student_id,
                'nim' => $row->nim,
                'full_name' => $row->full_name,
                'enrollment_status' => $row->enrollment_status,
                'status' => $status,
                'needs_regrade' => $row->submission_status === 'submitted' && $row->graded_at !== null,
                'score' => $row->score,
                'feedback' => $row->feedback,
                'attempt_count' => (int) ($row->attempt_count ?? 0),
                'latest_attempt' => $attempts->get($row->latest_attempt_id),
            ];
        }));

        return $rows;
    }

    public function findForViewer(AssignmentSubmission $submission, User $actor): AssignmentSubmission
    {
        $submission = AssignmentSubmission::query()
            ->with(['assignment.section.courseOffering.course', 'student', 'attempts.attachments.mediaFile'])
            ->findOrFail($submission->id);
        $offering = $submission->assignment->section->courseOffering;
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);

        return $this->withEnrollmentStatuses(collect([$submission]), $offering)->first();
    }

    public function grade(
        AssignmentSubmission $submission,
        int|float|string|null $score,
        ?string $feedback,
        User $actor,
    ): AssignmentSubmission {
        $assignmentId = AssignmentSubmission::query()->whereKey($submission->id)->value('assignment_id');
        $assignment = Assignment::query()->findOrFail($assignmentId);

        $submissionId = DB::transaction(function () use ($assignment, $submission, $score, $feedback, $actor) {
            [$offering, $assignment] = $this->lockAssignmentForGrading($assignment, $actor);
            $submission = AssignmentSubmission::query()
                ->where('assignment_id', $assignment->id)
                ->lockForUpdate()
                ->findOrFail($submission->id);
            $latestAttempt = $submission->attempts()->lockForUpdate()->first();

            $values = $this->validatedGradeValues($assignment, $score, $feedback, 'score');
            $this->assertSubmittable($submission, $latestAttempt, 'submission');
            $this->persistGrade($submission, $latestAttempt, $values, $actor);

            return $submission->id;
        });

        $graded = $this->findForViewer(AssignmentSubmission::findOrFail($submissionId), $actor);
        $this->notifications->assignmentGraded($graded);

        return $graded;
    }

    /**
     * @param  array<int, array{assignment_submission_id: string, score?: int|float|string|null, feedback?: string|null}>  $entries
     * @return Collection<int, AssignmentSubmission>
     */
    public function gradeMany(Assignment $assignment, array $entries, User $actor): Collection
    {
        if ($entries === [] || count($entries) > self::MAX_BATCH) {
            throw ValidationException::withMessages([
                'entries' => 'Pilih 1 sampai '.self::MAX_BATCH.' pengumpulan untuk dinilai.',
            ]);
        }

        $submissionIds = array_column($entries, 'assignment_submission_id');
        if (count($submissionIds) !== count(array_unique($submissionIds))) {
            throw ValidationException::withMessages([
                'entries' => 'Pengumpulan yang sama tidak boleh dipilih lebih dari sekali.',
            ]);
        }

        $gradedIds = DB::transaction(function () use ($assignment, $entries, $submissionIds, $actor) {
            [$offering, $assignment] = $this->lockAssignmentForGrading($assignment, $actor);
            $submissions = AssignmentSubmission::query()
                ->where('assignment_id', $assignment->id)
                ->whereIn('id', $submissionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $attempts = SubmissionAttempt::query()
                ->whereIn('assignment_submission_id', $submissions->keys())
                ->orderBy('assignment_submission_id')
                ->orderByDesc('attempt_number')
                ->lockForUpdate()
                ->get()
                ->unique('assignment_submission_id')
                ->keyBy('assignment_submission_id');

            $errors = [];
            $validated = [];

            foreach ($entries as $index => $entry) {
                $line = $index + 1;
                if (! is_array($entry)) {
                    $errors["entries.{$index}"][] = "Baris {$line}: data pengumpulan tidak valid.";

                    continue;
                }
                $id = $entry['assignment_submission_id'] ?? null;
                $submission = is_string($id) ? $submissions->get($id) : null;
                $latestAttempt = $submission ? $attempts->get($submission->id) : null;

                if ($submission === null || $latestAttempt === null || $submission->status === 'not_submitted') {
                    $errors["entries.{$index}.assignment_submission_id"][] = "Baris {$line}: mahasiswa belum mengumpulkan atau pengumpulan bukan milik tugas ini.";

                    continue;
                }

                try {
                    $values = $this->validatedGradeValues(
                        $assignment,
                        $entry['score'] ?? null,
                        $entry['feedback'] ?? null,
                        "entries.{$index}.score",
                    );
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $errors[$field][] = "Baris {$line}: {$message}";
                        }
                    }

                    continue;
                }

                $validated[] = [$submission, $latestAttempt, $values];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($validated as [$submission, $latestAttempt, $values]) {
                $this->persistGrade($submission, $latestAttempt, $values, $actor);
            }

            return collect($validated)->map(fn (array $row) => $row[0]->id);
        });

        $graded = AssignmentSubmission::query()
            ->with(['assignment.section.courseOffering.course', 'student', 'attempts.attachments.mediaFile'])
            ->whereIn('id', $gradedIds)
            ->get()
            ->keyBy('id');
        $offering = $assignment->section?->courseOffering ?? $this->offeringForAssignment($assignment);

        $result = $this->withEnrollmentStatuses(
            $gradedIds->map(fn (string $id) => $graded->get($id)),
            $offering,
        );

        $result->each(fn (AssignmentSubmission $submission) => $this->notifications->assignmentGraded($submission));

        return $result;
    }

    private function assignmentForViewer(Assignment $assignment, User $actor): Assignment
    {
        $assignment = Assignment::query()
            ->with(['section.courseOffering.course'])
            ->findOrFail($assignment->id);
        Gate::forUser($actor)->authorize('viewSubmissions', $assignment->section->courseOffering);

        return $assignment;
    }

    /** @return array{0: CourseOffering, 1: Assignment} */
    private function lockAssignmentForGrading(Assignment $assignment, User $actor): array
    {
        $sectionId = Assignment::query()->whereKey($assignment->id)->value('course_section_id');
        $offeringId = DB::table('course_sections')->where('id', $sectionId)->value('course_offering_id');
        $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offeringId);
        Gate::forUser($actor)->authorize('manageGrading', $offering);
        $assignment = $offering->assignments()->lockForUpdate()->findOrFail($assignment->id);

        return [$offering, $assignment];
    }

    private function offeringForAssignment(Assignment $assignment): CourseOffering
    {
        $assignment->loadMissing('section.courseOffering');

        return $assignment->section->courseOffering;
    }

    private function validatedGradeValues(
        Assignment $assignment,
        int|float|string|null $score,
        ?string $feedback,
        string $errorKey,
    ): array {
        if ($score === null) {
            throw ValidationException::withMessages([
                $errorKey => 'Nilai wajib diisi.',
            ]);
        }

        $normalizedScore = null;
        if ($score !== null) {
            $scoreText = (string) $score;
            if (! preg_match('/\A\d+(?:\.\d{1,2})?\z/', $scoreText)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Nilai harus berupa angka nonnegatif dengan maksimal dua angka desimal.',
                ]);
            }

            $scoreHundredths = (int) round((float) $scoreText * 100);
            $maximumHundredths = (int) round((float) $assignment->max_score * 100);
            if ($scoreHundredths > $maximumHundredths) {
                throw ValidationException::withMessages([
                    $errorKey => 'Nilai tidak boleh melebihi nilai maksimum tugas.',
                ]);
            }

            $normalizedScore = number_format($scoreHundredths / 100, 2, '.', '');
        }

        if ($feedback !== null && mb_strlen($feedback) > 10000) {
            throw ValidationException::withMessages([
                'feedback' => 'Umpan balik maksimal 10.000 karakter.',
            ]);
        }

        return ['score' => $normalizedScore, 'feedback' => $feedback];
    }

    private function assertSubmittable(
        AssignmentSubmission $submission,
        ?SubmissionAttempt $latestAttempt,
        string $errorKey,
    ): void {
        if ($latestAttempt === null || ! in_array($submission->status, ['submitted', 'graded'], true)) {
            throw ValidationException::withMessages([
                $errorKey => 'Mahasiswa belum mengumpulkan tugas ini sehingga belum dapat dinilai.',
            ]);
        }
    }

    /** @param array{score: string|null, feedback: string|null} $values */
    private function persistGrade(
        AssignmentSubmission $submission,
        SubmissionAttempt $latestAttempt,
        array $values,
        User $actor,
    ): void {
        $old = $this->gradeSnapshot($submission);
        $submission->fill($values + [
            'status' => 'graded',
            'graded_by' => $actor->id,
            'graded_at' => now(),
        ])->save();
        $this->audit->log(
            'submission.graded',
            'academic',
            $submission,
            $old + ['latest_attempt_id' => $latestAttempt->id],
            $this->gradeSnapshot($submission->refresh()) + ['latest_attempt_id' => $latestAttempt->id],
            $actor->id,
        );
    }

    private function withEnrollmentStatuses(
        Collection $submissions,
        CourseOffering $offering,
    ): Collection {
        $statuses = DB::table('enrollments')
            ->where('course_offering_id', $offering->id)
            ->whereIn('student_id', $submissions->pluck('student_id')->unique())
            ->pluck('status', 'student_id');

        return $submissions->map(function (AssignmentSubmission $submission) use ($statuses) {
            $submission->setAttribute('enrollment_status', $statuses->get($submission->student_id));

            return $submission;
        });
    }

    private function gradeSnapshot(AssignmentSubmission $submission): array
    {
        return Arr::only($submission->getAttributes(), [
            'status',
            'score',
            'feedback',
            'graded_by',
            'graded_at',
        ]);
    }
}
