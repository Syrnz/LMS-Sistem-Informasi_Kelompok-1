<?php

namespace App\Services\Reports;

use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laporan akademik lintas kelas (hanya baca). Semua agregat dihitung dengan beberapa query
 * GROUP BY yang di-merge di PHP (lihat OfferingMetrics), tanpa query per kelas dan tanpa cache.
 */
class AcademicReportService
{
    public function __construct(private readonly OfferingMetrics $metrics) {}

    /**
     * Normalisasi filter dan batasi ke cakupan prodi pengguna. Otorisasi (403) dilakukan
     * ReportFilterRequest sebelum method ini dipanggil.
     *
     * @param  array{semester_id?: ?string, study_program_id?: ?string, q?: ?string, page?: int|string|null}  $input
     */
    public function resolveFilter(User $actor, array $input): ReportFilter
    {
        $programId = filled($input['study_program_id'] ?? null) ? (string) $input['study_program_id'] : null;

        if ($programId !== null) {
            $programIds = [$programId];
        } elseif ($actor->hasRole('super_admin')) {
            $programIds = null;
        } else {
            $programIds = $actor->managedStudyProgramIds();
        }

        return new ReportFilter(
            semester: $this->resolveSemester(filled($input['semester_id'] ?? null) ? (string) $input['semester_id'] : null),
            programIds: $programIds,
            studyProgramId: $programId,
            search: trim((string) ($input['q'] ?? '')),
            page: max(1, (int) ($input['page'] ?? 1)),
        );
    }

    /**
     * Semester yang dipilih; default semester aktif, lalu semester dengan tanggal mulai terbaru.
     */
    private function resolveSemester(?string $semesterId): ?Semester
    {
        if ($semesterId !== null) {
            return Semester::query()->find($semesterId);
        }

        return Semester::query()->where('is_active', true)->first()
            ?? Semester::query()->orderByDesc('start_date')->orderByDesc('id')->first();
    }

    /**
     * Pilihan filter untuk tampilan web: semester dan prodi dalam cakupan.
     *
     * @return array{semesters: Collection<int, Semester>, programs: Collection<int, object>}
     */
    public function filterOptions(User $actor): array
    {
        $programs = DB::table('study_programs')
            ->when(! $actor->hasRole('super_admin'), fn (QueryBuilder $query) => $query
                ->whereIn('id', $actor->managedStudyProgramIds()))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        return [
            'semesters' => Semester::query()->orderByDesc('start_date')->orderByDesc('id')->limit(30)->get(['id', 'name', 'is_active']),
            'programs' => $programs,
        ];
    }

    /**
     * Query agregat utama untuk pemeriksaan kompilasi dan pengecekan manual di PostgreSQL.
     *
     * @return array<string, QueryBuilder>
     */
    public function aggregateQueries(User $actor, ?string $semesterId, ?string $studyProgramId): array
    {
        $filter = $this->resolveFilter($actor, ['semester_id' => $semesterId, 'study_program_id' => $studyProgramId]);
        $ids = $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES);
        $queries = [
            'offering_counts' => $this->offeringCountsQuery($filter),
            'unique_students' => $this->uniqueStudentsQuery($filter),
            'lecturer_count' => $this->lecturerCountQuery($filter),
            'at_risk' => $this->atRiskQuery($filter),
            'lecturer_list' => $this->lecturerListQuery($filter),
        ];

        foreach ($this->metrics->queries($ids) as $name => $query) {
            $queries['metric_'.$name] = $query;
        }

        return $queries;
    }

    /**
     * @return array{
     *     semester: ?array{id: string, name: string},
     *     active_offerings: int,
     *     reported_offerings: int,
     *     unique_students: int,
     *     lecturers: int,
     *     average_attendance: ?float,
     *     published_offering_percentage: ?float,
     *     average_final_score: ?float,
     *     letter_distribution: array<string, int>
     * }
     */
    public function summary(ReportFilter $filter): array
    {
        $summary = [
            'semester' => $filter->semester === null ? null : ['id' => $filter->semester->id, 'name' => $filter->semester->name],
            'active_offerings' => 0,
            'reported_offerings' => 0,
            'unique_students' => 0,
            'lecturers' => 0,
            'average_attendance' => null,
            'published_offering_percentage' => null,
            'average_final_score' => null,
            'letter_distribution' => array_fill_keys(MetricDefinitions::letters(), 0),
        ];

        if ($filter->semester === null) {
            return $summary;
        }

        foreach ($this->offeringCountsQuery($filter)->get() as $row) {
            $summary['reported_offerings'] += (int) $row->offering_count;
            if ($row->status === 'active') {
                $summary['active_offerings'] = (int) $row->offering_count;
            }
        }

        $summary['unique_students'] = (int) ($this->uniqueStudentsQuery($filter)->value('student_count') ?? 0);
        $summary['lecturers'] = (int) ($this->lecturerCountQuery($filter)->value('lecturer_count') ?? 0);

        $perOffering = $this->metrics->forOfferings($this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES));
        $attended = 0;
        $slots = 0;
        $published = 0;
        $publishedOfferings = 0;
        $scoreSum = 0.0;

        foreach ($perOffering as $metric) {
            $attended += $metric['attended'];
            $slots += $metric['participants'] * $metric['completed_sessions'];
            $published += $metric['published_count'];
            $scoreSum += $metric['final_score_sum'];
            $publishedOfferings += $metric['published_count'] > 0 ? 1 : 0;

            foreach ($metric['letters'] as $letter => $count) {
                $summary['letter_distribution'][$letter] += $count;
            }
        }

        $summary['average_attendance'] = MetricDefinitions::percentage($attended, $slots);
        $summary['published_offering_percentage'] = MetricDefinitions::percentage($publishedOfferings, $summary['reported_offerings']);
        $summary['average_final_score'] = $published > 0 ? round($scoreSum / $published, 1) : null;

        return $summary;
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function offerings(ReportFilter $filter): LengthAwarePaginator
    {
        $rows = $this->emptyPaginator($filter);

        if ($filter->semester !== null) {
            $rows = $this->offeringsQuery($filter)->paginate($this->perPage(), ['*'], 'page', $filter->page);
        }

        $rows->setCollection($this->decorateOfferings($rows->getCollection(), $filter));

        return $rows;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function allOfferings(ReportFilter $filter): Collection
    {
        if ($filter->semester === null) {
            return collect();
        }

        return $this->decorateOfferings($this->limitedRows($this->offeringsQuery($filter)), $filter);
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function atRiskStudents(ReportFilter $filter): LengthAwarePaginator
    {
        $rows = $this->emptyPaginator($filter);

        if ($filter->semester !== null) {
            $rows = $this->atRiskQuery($filter)->paginate($this->perPage(), ['*'], 'page', $filter->page);
        }

        $rows->setCollection($this->decorateAtRisk($rows->getCollection()));

        return $rows;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function allAtRiskStudents(ReportFilter $filter): Collection
    {
        if ($filter->semester === null) {
            return collect();
        }

        return $this->decorateAtRisk($this->limitedRows($this->atRiskQuery($filter)));
    }

    /** @return LengthAwarePaginator<int, array<string, mixed>> */
    public function lecturerWorkload(ReportFilter $filter): LengthAwarePaginator
    {
        $rows = $this->emptyPaginator($filter);

        if ($filter->semester !== null) {
            $rows = $this->lecturerListQuery($filter)->paginate($this->perPage(), ['*'], 'page', $filter->page);
        }

        $rows->setCollection($this->decorateWorkload($rows->getCollection(), $filter));

        return $rows;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function allLecturerWorkload(ReportFilter $filter): Collection
    {
        if ($filter->semester === null) {
            return collect();
        }

        return $this->decorateWorkload($this->limitedRows($this->lecturerListQuery($filter)), $filter);
    }

    /**
     * Subquery id kelas dalam cakupan: semester terpilih, prodi dalam cakupan, dan status yang dilaporkan.
     *
     * @param  array<int, string>  $statuses
     */
    private function offeringIds(ReportFilter $filter, array $statuses): QueryBuilder
    {
        return DB::table('course_offerings')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('course_offerings.semester_id', $filter->semesterId)
            ->whereIn('course_offerings.status', $statuses)
            ->when($filter->programIds !== null, fn (QueryBuilder $query) => $query
                ->whereIn('courses.study_program_id', $filter->programIds))
            ->select('course_offerings.id');
    }

    private function offeringCountsQuery(ReportFilter $filter): QueryBuilder
    {
        return DB::table('course_offerings')
            ->whereIn('course_offerings.id', $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES))
            ->select('course_offerings.status')
            ->selectRaw('COUNT(*) AS offering_count')
            ->groupBy('course_offerings.status');
    }

    private function uniqueStudentsQuery(ReportFilter $filter): QueryBuilder
    {
        return DB::table('enrollments')
            ->whereIn('enrollments.course_offering_id', $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES))
            ->whereIn('enrollments.status', MetricDefinitions::PARTICIPANT_STATUSES)
            ->selectRaw('COUNT(DISTINCT enrollments.student_id) AS student_count');
    }

    private function lecturerCountQuery(ReportFilter $filter): QueryBuilder
    {
        return DB::table('offering_lecturers')
            ->whereIn('offering_lecturers.course_offering_id', $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES))
            ->selectRaw('COUNT(DISTINCT offering_lecturers.lecturer_id) AS lecturer_count');
    }

    private function offeringsQuery(ReportFilter $filter): QueryBuilder
    {
        $query = DB::table('course_offerings')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->whereIn('course_offerings.id', $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES))
            ->select([
                'course_offerings.id',
                'course_offerings.class_code',
                'course_offerings.status',
                'courses.code as course_code',
                'courses.name as course_name',
            ]);

        if ($filter->search !== '') {
            $like = '%'.mb_strtolower($filter->search).'%';
            $query->where(fn (QueryBuilder $courses) => $courses
                ->whereRaw('LOWER(courses.code) LIKE ?', [$like])
                ->orWhereRaw('LOWER(courses.name) LIKE ?', [$like]));
        }

        return $query
            ->orderBy('courses.code')
            ->orderBy('course_offerings.class_code')
            ->orderBy('course_offerings.id');
    }

    /**
     * Mahasiswa berisiko: persentase kehadiran di bawah ambang pada kelas aktif dengan minimal
     * pertemuan selesai. Perbandingan memakai perkalian silang agar tidak ada pembagian bilangan bulat
     * dan tidak ada alias SELECT di WHERE/ORDER BY (hanya alias tabel).
     */
    private function atRiskQuery(ReportFilter $filter): QueryBuilder
    {
        $sessionTotals = DB::table('class_sessions')
            ->where('class_sessions.status', MetricDefinitions::COUNTED_SESSION_STATUS)
            ->select('class_sessions.course_offering_id')
            ->selectRaw('COUNT(*) AS total_sessions')
            ->groupBy('class_sessions.course_offering_id');

        $attendanceCounts = DB::table('attendances')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
            ->where('class_sessions.status', MetricDefinitions::COUNTED_SESSION_STATUS)
            ->whereIn('attendances.status', MetricDefinitions::ATTENDED_STATUSES)
            ->select('class_sessions.course_offering_id', 'attendances.student_id')
            ->selectRaw('COUNT(*) AS attended_count')
            ->groupBy('class_sessions.course_offering_id', 'attendances.student_id');

        $threshold = (float) config('lms.reports.attendance_risk_threshold', 75);
        $minimumSessions = max(1, (int) config('lms.reports.min_sessions_for_risk', 4));

        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'enrollments.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->joinSub($sessionTotals, 'session_totals', 'session_totals.course_offering_id', '=', 'enrollments.course_offering_id')
            ->leftJoinSub($attendanceCounts, 'attendance_counts', function ($join) {
                $join->on('attendance_counts.course_offering_id', '=', 'enrollments.course_offering_id')
                    ->on('attendance_counts.student_id', '=', 'enrollments.student_id');
            })
            ->whereIn('enrollments.course_offering_id', $this->offeringIds($filter, ['active']))
            ->whereIn('enrollments.status', MetricDefinitions::PARTICIPANT_STATUSES)
            ->where('session_totals.total_sessions', '>=', $minimumSessions)
            ->whereRaw('COALESCE(attendance_counts.attended_count, 0) * 100.0 < CAST(? AS DECIMAL(6,2)) * session_totals.total_sessions', [$threshold])
            ->select([
                'students.nim',
                'students.full_name',
                'courses.code as course_code',
                'courses.name as course_name',
                'course_offerings.class_code',
                'session_totals.total_sessions',
                'attendance_counts.attended_count',
            ])
            ->orderByRaw('COALESCE(attendance_counts.attended_count, 0) * 1.0 / NULLIF(session_totals.total_sessions, 0)')
            ->orderBy('students.nim')
            ->orderBy('courses.code')
            ->orderBy('course_offerings.class_code');
    }

    private function lecturerListQuery(ReportFilter $filter): QueryBuilder
    {
        $ids = $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES);

        return DB::table('lecturers')
            ->whereExists(fn (QueryBuilder $teaching) => $teaching
                ->selectRaw('1')
                ->from('offering_lecturers')
                ->whereColumn('offering_lecturers.lecturer_id', 'lecturers.id')
                ->whereIn('offering_lecturers.course_offering_id', $ids))
            ->select(['lecturers.id', 'lecturers.full_name', 'lecturers.nidn'])
            ->orderBy('lecturers.full_name')
            ->orderBy('lecturers.id');
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function decorateOfferings(Collection $rows, ReportFilter $filter): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $offeringIds = $rows->pluck('id')->all();
        $metrics = $this->metrics->forOfferings($offeringIds);
        $coordinators = DB::table('offering_lecturers')
            ->join('lecturers', 'lecturers.id', '=', 'offering_lecturers.lecturer_id')
            ->whereIn('offering_lecturers.course_offering_id', $offeringIds)
            ->where('offering_lecturers.teaching_role', 'coordinator')
            ->orderBy('lecturers.full_name')
            ->get(['offering_lecturers.course_offering_id', 'lecturers.full_name'])
            ->unique('course_offering_id')
            ->pluck('full_name', 'course_offering_id');

        $semesterEnded = $filter->semester !== null
            && $filter->semester->end_date->toDateString() < now('Asia/Jakarta')->toDateString();
        $pendingThreshold = (int) config('lms.reports.pending_threshold', 10);

        return $rows->map(function (object $row) use ($metrics, $coordinators, $semesterEnded, $pendingThreshold): array {
            $metric = $metrics[$row->id] ?? $this->metrics->empty();
            $pending = $metric['pending_assignments'] + $metric['pending_essays'];
            $isPublished = $metric['published_count'] > 0;
            $reasons = [];

            if ($semesterEnded && ! $isPublished && $metric['participants'] > 0) {
                $reasons[] = 'semester_ended_unpublished';
            }

            if ($pending > $pendingThreshold) {
                $reasons[] = 'pending_over_threshold';
            }

            return [
                'offering_id' => $row->id,
                'course_code' => $row->course_code,
                'course_name' => $row->course_name,
                'class_code' => $row->class_code,
                'offering_status' => $row->status,
                'coordinator_name' => $coordinators[$row->id] ?? null,
                'participants' => $metric['participants'],
                'average_attendance' => MetricDefinitions::percentage($metric['attended'], $metric['participants'] * $metric['completed_sessions']),
                'assignments_submitted' => $metric['assignments_submitted'],
                'assignments_graded' => $metric['assignments_graded'],
                'assignments_graded_percentage' => MetricDefinitions::percentage($metric['assignments_graded'], $metric['assignments_submitted']),
                'pending_assessments' => $pending,
                'final_grade_status' => $isPublished ? 'published' : 'not_published',
                'final_grade_published_at' => $metric['first_published_at'] === null
                    ? null
                    : CarbonImmutable::parse($metric['first_published_at'])->timezone('Asia/Jakarta')->toIso8601String(),
                'average_final_score' => $isPublished ? round($metric['final_score_sum'] / $metric['published_count'], 1) : null,
                'is_problematic' => $reasons !== [],
                'problem_reasons' => $reasons,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function decorateAtRisk(Collection $rows): Collection
    {
        return $rows->map(function (object $row): array {
            $attended = (int) ($row->attended_count ?? 0);
            $total = (int) $row->total_sessions;

            return [
                'nim' => $row->nim,
                'full_name' => $row->full_name,
                'course_code' => $row->course_code,
                'course_name' => $row->course_name,
                'class_code' => $row->class_code,
                'attended_sessions' => $attended,
                'total_sessions' => $total,
                'attendance_percentage' => MetricDefinitions::percentage($attended, $total),
            ];
        })->values();
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function decorateWorkload(Collection $rows, ReportFilter $filter): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        $assignments = DB::table('offering_lecturers')
            ->whereIn('offering_lecturers.lecturer_id', $rows->pluck('id')->all())
            ->whereIn('offering_lecturers.course_offering_id', $this->offeringIds($filter, MetricDefinitions::REPORTED_OFFERING_STATUSES))
            ->get(['offering_lecturers.lecturer_id', 'offering_lecturers.course_offering_id', 'offering_lecturers.teaching_role'])
            ->groupBy('lecturer_id');
        $metrics = $this->metrics->forOfferings($assignments->flatten(1)->pluck('course_offering_id')->unique()->values()->all());

        return $rows->map(function (object $row) use ($assignments, $metrics): array {
            $teaching = $assignments->get($row->id, collect());
            $students = 0;
            $pending = 0;
            $unpublished = 0;

            foreach ($teaching as $assignment) {
                $metric = $metrics[$assignment->course_offering_id] ?? $this->metrics->empty();
                $students += $metric['participants'];
                $unpublished += $metric['published_count'] > 0 ? 0 : 1;

                if (in_array($assignment->teaching_role, MetricDefinitions::GRADING_TEACHING_ROLES, true)) {
                    $pending += $metric['pending_assignments'] + $metric['pending_essays'];
                }
            }

            return [
                'full_name' => $row->full_name,
                'nidn' => $row->nidn,
                'offerings' => $teaching->pluck('course_offering_id')->unique()->count(),
                'students' => $students,
                'pending_assessments' => $pending,
                'unpublished_offerings' => $unpublished,
            ];
        })->values();
    }

    private function perPage(): int
    {
        return max(1, (int) config('lms.reports.per_page', 20));
    }

    /** @return LengthAwarePaginator<int, mixed> */
    private function emptyPaginator(ReportFilter $filter): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, $this->perPage(), $filter->page);
    }

    /**
     * Ambil semua baris untuk ekspor, dengan batas baris agar memori terjaga.
     *
     * @return Collection<int, object>
     */
    private function limitedRows(QueryBuilder $query): Collection
    {
        $maxRows = (int) config('lms.reports.csv_max_rows', 5000);
        $rows = $query->limit($maxRows + 1)->get();

        if ($maxRows < 1 || $rows->count() > $maxRows) {
            throw ValidationException::withMessages([
                'report' => 'Jumlah baris melebihi batas ekspor CSV. Persempit filter semester atau prodi.',
            ]);
        }

        return $rows;
    }
}
