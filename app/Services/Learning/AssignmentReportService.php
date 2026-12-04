<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssignmentReportService
{
    /**
     * @param  array{q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, assignments: array<int, array<string, mixed>>, summary: array<string, int|float|null>}
     */
    public function forOffering(CourseOffering $offering, array $filters, User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAssignmentReport', $offering);

        $assignmentRows = $this->assignmentQuery($offering)
            ->orderBy('assignments.due_at')
            ->orderBy('assignments.created_at')
            ->orderBy('assignments.id')
            ->get();
        $assignments = $assignmentRows->map(fn (object $row): array => [
            'id' => $row->id,
            'title' => $row->title,
            'max_score' => $row->max_score,
            'status' => $row->status,
            'due_at' => $row->due_at,
            'section_title' => $row->section_title,
        ])->all();

        $query = $this->studentQuery($offering);
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn (QueryBuilder $students) => $students
                ->whereRaw('lower(students.nim) like ?', [$like])
                ->orWhereRaw('lower(students.full_name) like ?', [$like]));
        }

        $rows = $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->orderBy('students.id')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? config('lms.assignments.report_per_page', 20)))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();

        $assignmentIds = array_column($assignments, 'id');
        $studentIds = $rows->getCollection()->pluck('student_id')->all();
        $submissions = $this->latestSubmissions($offering, $assignmentIds, $studentIds);
        $submissionsByStudent = $submissions->groupBy('student_id');

        $rows->setCollection($rows->getCollection()->map(function (object $student) use ($assignments, $submissionsByStudent): array {
            $studentSubmissions = $submissionsByStudent->get($student->student_id, collect())->keyBy('assignment_id');
            $cells = [];
            $gradedScores = [];
            $lateCount = 0;
            $missingCount = 0;
            $gradedCount = 0;

            foreach ($assignments as $assignment) {
                $submission = $studentSubmissions->get($assignment['id']);
                if ($submission === null) {
                    $cells[$assignment['id']] = [
                        'status' => 'not_submitted',
                        'attempt_number' => null,
                        'is_late' => false,
                        'score' => null,
                    ];
                    $missingCount++;

                    continue;
                }

                $isGraded = $submission->submission_status === 'graded';
                $isLate = (bool) $submission->is_late;
                $cells[$assignment['id']] = [
                    'status' => $isGraded ? 'graded' : ($isLate ? 'late' : 'submitted'),
                    'attempt_number' => (int) $submission->attempt_number,
                    'is_late' => $isLate,
                    'score' => $isGraded ? $submission->score : null,
                ];
                $lateCount += (int) $isLate;
                $gradedCount += (int) $isGraded;
                if ($isGraded && $submission->score !== null) {
                    $gradedScores[] = (float) $submission->score;
                }
            }

            return [
                'student_id' => $student->student_id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'enrollment_status' => $student->enrollment_status,
                'cells' => $cells,
                'average_score' => $gradedScores === [] ? null : round(array_sum($gradedScores) / count($gradedScores), 2),
                'graded_count' => $gradedCount,
                'late_count' => $lateCount,
                'missing_count' => $missingCount,
            ];
        }));

        $summary = $this->summary($offering, count($assignments), $this->studentQuery($offering)->count('enrollments.id'));

        return ['rows' => $rows, 'assignments' => $assignments, 'summary' => $summary];
    }

    /** @return array{filename: string, content: string} */
    public function csvForOffering(CourseOffering $offering, User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAssignmentReport', $offering);
        $participantCount = $this->studentQuery($offering)->count('enrollments.id');
        $maxRows = (int) config('lms.assignments.report_csv_max_rows', 5000);

        if ($maxRows < 1 || $participantCount > $maxRows) {
            throw ValidationException::withMessages([
                'report' => 'Jumlah peserta melebihi batas ekspor CSV. Gunakan pencarian atau tampilkan laporan secara bertahap.',
            ]);
        }

        $stream = fopen('php://temp', 'r+');
        $page = 1;
        do {
            $report = $this->forOffering($offering, ['per_page' => 100, 'page' => $page], $actor);
            $assignments = $report['assignments'];

            if ($page === 1) {
                $header = ['NIM', 'Nama', 'Status enrollment', 'Rata-rata nilai', 'Terlambat', 'Belum mengumpulkan'];
                foreach ($assignments as $assignment) {
                    $header[] = $assignment['section_title'].' - '.$assignment['title'].' - Status';
                    $header[] = $assignment['section_title'].' - '.$assignment['title'].' - Nilai';
                }
                fputcsv($stream, array_map($this->safeCell(...), $header), ';', '"', '');
            }

            foreach ($report['rows'] as $row) {
                $cells = [
                    $row['nim'],
                    $row['full_name'],
                    $this->enrollmentLabel($row['enrollment_status']),
                    $row['average_score'] === null ? '-' : number_format($row['average_score'], 2, ',', '.'),
                    $row['late_count'],
                    $row['missing_count'],
                ];

                foreach ($assignments as $assignment) {
                    $cell = $row['cells'][$assignment['id']];
                    $cells[] = $this->statusLabel($cell['status']);
                    $cells[] = $cell['score'] === null ? '-' : number_format((float) $cell['score'], 2, ',', '.');
                }

                fputcsv($stream, array_map($this->safeCell(...), $cells), ';', '"', '');
            }

            $lastPage = $report['rows']->lastPage();
            $page++;
        } while ($page <= $lastPage);

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $offering->loadMissing(['course', 'semester']);
        $slug = Str::slug($offering->course->code.'-'.$offering->class_code.'-'.$offering->semester->name);

        return [
            'filename' => 'rekap-tugas-'.($slug !== '' ? $slug : 'kelas').'.csv',
            'content' => $content,
        ];
    }

    private function assignmentQuery(CourseOffering $offering): QueryBuilder
    {
        return DB::table('assignments')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->where('course_sections.course_offering_id', $offering->id)
            ->whereIn('assignments.status', ['published', 'closed'])
            ->select([
                'assignments.id',
                'assignments.title',
                'assignments.max_score',
                'assignments.status',
                'assignments.due_at',
                'assignments.created_at',
                'course_sections.title as section_title',
            ]);
    }

    private function studentQuery(CourseOffering $offering): QueryBuilder
    {
        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.course_offering_id', $offering->id)
            ->where(function (QueryBuilder $participants) use ($offering) {
                $participants->whereIn('enrollments.status', ['active', 'completed'])
                    ->orWhere(function (QueryBuilder $dropped) use ($offering) {
                        $dropped->where('enrollments.status', 'dropped')
                            ->whereExists(function (QueryBuilder $history) use ($offering) {
                                $history->selectRaw('1')
                                    ->from('assignment_submissions as historical_submissions')
                                    ->join('submission_attempts as historical_attempts', 'historical_attempts.assignment_submission_id', '=', 'historical_submissions.id')
                                    ->join('assignments as historical_assignments', 'historical_assignments.id', '=', 'historical_submissions.assignment_id')
                                    ->join('course_sections as historical_sections', 'historical_sections.id', '=', 'historical_assignments.course_section_id')
                                    ->whereColumn('historical_submissions.student_id', 'enrollments.student_id')
                                    ->where('historical_sections.course_offering_id', $offering->id)
                                    ->whereIn('historical_assignments.status', ['published', 'closed']);
                            });
                    });
            })
            ->select([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
            ]);
    }

    /** @return Collection<int, object> */
    private function latestSubmissions(CourseOffering $offering, array $assignmentIds, array $studentIds)
    {
        if ($assignmentIds === [] || $studentIds === []) {
            return collect();
        }

        $latestAttempts = DB::table('submission_attempts')
            ->select('assignment_submission_id')
            ->selectRaw('MAX(attempt_number) AS latest_attempt_number')
            ->groupBy('assignment_submission_id');

        return DB::table('assignment_submissions as submissions')
            ->joinSub($latestAttempts, 'latest_numbers', fn ($join) => $join
                ->on('latest_numbers.assignment_submission_id', '=', 'submissions.id'))
            ->join('submission_attempts as latest_attempt', fn ($join) => $join
                ->on('latest_attempt.assignment_submission_id', '=', 'submissions.id')
                ->on('latest_attempt.attempt_number', '=', 'latest_numbers.latest_attempt_number'))
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->where('course_sections.course_offering_id', $offering->id)
            ->whereIn('assignments.id', $assignmentIds)
            ->whereIn('submissions.student_id', $studentIds)
            ->select([
                'submissions.id',
                'submissions.assignment_id',
                'submissions.student_id',
                'submissions.status as submission_status',
                'submissions.score',
                'latest_attempt.attempt_number',
                'latest_attempt.is_late',
            ])
            ->get();
    }

    /** @return array<string, int|float|null> */
    private function summary(CourseOffering $offering, int $assignmentCount, int $studentCount): array
    {
        $latestAttempts = DB::table('submission_attempts')
            ->select('assignment_submission_id')
            ->selectRaw('MAX(attempt_number) AS latest_attempt_number')
            ->groupBy('assignment_submission_id');
        $totals = DB::table('assignment_submissions as submissions')
            ->joinSub($latestAttempts, 'latest_numbers', fn ($join) => $join
                ->on('latest_numbers.assignment_submission_id', '=', 'submissions.id'))
            ->join('submission_attempts as latest_attempt', fn ($join) => $join
                ->on('latest_attempt.assignment_submission_id', '=', 'submissions.id')
                ->on('latest_attempt.attempt_number', '=', 'latest_numbers.latest_attempt_number'))
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->join('enrollments', function ($join) use ($offering) {
                $join->on('enrollments.student_id', '=', 'submissions.student_id')
                    ->where('enrollments.course_offering_id', '=', $offering->id);
            })
            ->where('course_sections.course_offering_id', $offering->id)
            ->whereIn('assignments.status', ['published', 'closed'])
            ->whereIn('enrollments.status', ['active', 'completed', 'dropped'])
            ->selectRaw('COUNT(*) AS submitted_count')
            ->selectRaw('SUM(CASE WHEN latest_attempt.is_late THEN 1 ELSE 0 END) AS late_count')
            ->selectRaw("SUM(CASE WHEN submissions.status = 'graded' THEN 1 ELSE 0 END) AS graded_count")
            ->selectRaw("AVG(CASE WHEN submissions.status = 'graded' THEN submissions.score END) AS average_score")
            ->first();

        return [
            'student_count' => $studentCount,
            'assignment_count' => $assignmentCount,
            'late_count' => (int) ($totals->late_count ?? 0),
            'missing_count' => max(0, ($studentCount * $assignmentCount) - (int) ($totals->submitted_count ?? 0)),
            'graded_count' => (int) ($totals->graded_count ?? 0),
            'average_score' => $totals->average_score === null ? null : round((float) $totals->average_score, 2),
        ];
    }

    private function enrollmentLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Selesai',
            'dropped' => 'Mengundurkan diri',
            default => 'Aktif',
        };
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'graded' => 'Dinilai',
            'late' => 'Terlambat',
            'submitted' => 'Dikumpulkan',
            default => 'Belum dikumpulkan',
        };
    }

    private function safeCell(mixed $value): string
    {
        $value = (string) $value;
        $first = $value[0] ?? '';

        $risky = in_array($first, ['=', '@', "\t", "\r"], true)
            || (in_array($first, ['+', '-'], true) && ! preg_match('/^[+-]\d/', $value));

        return $risky ? "'".$value : $value;
    }
}
