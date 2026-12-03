<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceReportService
{
    /**
     * @param  array{q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, completed_sessions: int, minimum_percentage: float}
     */
    public function forOffering(CourseOffering $offering, array $filters, User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAttendanceReport', $offering);

        $completedSessions = $offering->classSessions()->where('status', 'completed')->count();
        $minimumPercentage = (float) config('lms.attendance.min_percentage', 75);
        $query = $this->reportQuery($offering);
        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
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
                min(100, max(1, (int) ($filters['per_page'] ?? config('lms.attendance.report_per_page', 20)))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();

        $rows->setCollection($rows->getCollection()->map(
            fn (object $row): array => $this->formatRow($row, $completedSessions, $minimumPercentage),
        ));

        return [
            'rows' => $rows,
            'completed_sessions' => $completedSessions,
            'minimum_percentage' => $minimumPercentage,
        ];
    }

    /**
     * @return array{percentage: float|null, completed_sessions: int, minimum_percentage: float, below_minimum: bool, counts: array<string, int>, sessions: Collection<int, array<string, mixed>>}
     */
    public function forStudent(CourseOffering $offering, User $student): array
    {
        Gate::forUser($student)->authorize('viewOwnAttendanceReport', $offering);
        $studentId = $student->student->id;
        $sessions = $offering->classSessions()
            ->where('status', 'completed')
            ->with(['attendances' => fn ($query) => $query
                ->where('student_id', $studentId)
                ->select(['id', 'class_session_id', 'student_id', 'status'])])
            ->orderBy('start_at')
            ->orderBy('meeting_number')
            ->get(['id', 'meeting_number', 'title', 'start_at', 'end_at', 'status']);

        $counts = [
            'present' => 0,
            'late' => 0,
            'excused' => 0,
            'absent' => 0,
            'unrecorded' => 0,
        ];

        foreach ($sessions as $session) {
            $status = $session->attendances->first()?->status;
            if ($status === null) {
                $counts['unrecorded']++;
            } else {
                $counts[$status]++;
            }
        }

        $completedCount = $sessions->count();
        $percentage = $completedCount > 0
            ? round(($counts['present'] + $counts['late']) / $completedCount * 100, 1)
            : null;
        $minimumPercentage = (float) config('lms.attendance.min_percentage', 75);
        $history = $sessions->map(fn ($session): array => [
            'id' => $session->id,
            'meeting_number' => $session->meeting_number,
            'title' => $session->title,
            'start_at' => $session->start_at?->toISOString(),
            'end_at' => $session->end_at?->toISOString(),
            'attendance_status' => $session->attendances->first()?->status,
        ]);

        return [
            'percentage' => $percentage,
            'completed_sessions' => $completedCount,
            'minimum_percentage' => $minimumPercentage,
            'below_minimum' => $percentage !== null && $percentage < $minimumPercentage,
            'counts' => $counts,
            'sessions' => $history,
        ];
    }

    /** @return array{filename: string, content: string} */
    public function csvForOffering(CourseOffering $offering, User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAttendanceReport', $offering);
        $query = $this->reportQuery($offering);
        $maxRows = (int) config('lms.attendance.report_csv_max_rows', 5000);
        $rowCount = (clone $query)->count('enrollments.id');

        if ($maxRows < 1 || $rowCount > $maxRows) {
            throw ValidationException::withMessages([
                'report' => 'Jumlah peserta melebihi batas ekspor CSV. Gunakan pencarian atau unduh laporan secara bertahap.',
            ]);
        }

        $completedSessions = $offering->classSessions()->where('status', 'completed')->count();
        $minimumPercentage = (float) config('lms.attendance.min_percentage', 75);
        $rows = $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->orderBy('students.id')
            ->get()
            ->map(fn (object $row): array => $this->formatRow($row, $completedSessions, $minimumPercentage));

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, [
            'NIM',
            'Nama',
            'Status enrollment',
            'Hadir',
            'Terlambat',
            'Izin/sakit',
            'Alpa',
            'Belum dicatat',
            'Persentase',
        ], ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->safeCell(...), [
                $row['nim'],
                $row['full_name'],
                $row['enrollment_status'] === 'dropped' ? 'Mengundurkan diri' : 'Aktif',
                $row['counts']['present'],
                $row['counts']['late'],
                $row['counts']['excused'],
                $row['counts']['absent'],
                $row['counts']['unrecorded'],
                $row['percentage'] === null ? '-' : number_format($row['percentage'], 1, ',', '').'%',
            ]), ';', '"', '');
        }

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $offering->loadMissing(['course', 'semester']);
        $name = Str::slug($offering->course->code.'-'.$offering->class_code.'-'.$offering->semester->name);

        return [
            'filename' => 'rekap-presensi-'.($name !== '' ? $name : 'kelas').'.csv',
            'content' => $content,
        ];
    }

    private function reportQuery(CourseOffering $offering): QueryBuilder
    {
        $completedCounts = DB::table('attendances')
            ->join('class_sessions as report_sessions', 'report_sessions.id', '=', 'attendances.class_session_id')
            ->where('report_sessions.course_offering_id', $offering->id)
            ->where('report_sessions.status', 'completed')
            ->select('attendances.student_id')
            ->selectRaw("SUM(CASE WHEN attendances.status = 'present' THEN 1 ELSE 0 END) AS present_count")
            ->selectRaw("SUM(CASE WHEN attendances.status = 'late' THEN 1 ELSE 0 END) AS late_count")
            ->selectRaw("SUM(CASE WHEN attendances.status = 'excused' THEN 1 ELSE 0 END) AS excused_count")
            ->selectRaw("SUM(CASE WHEN attendances.status = 'absent' THEN 1 ELSE 0 END) AS absent_count")
            ->selectRaw('COUNT(*) AS recorded_count')
            ->groupBy('attendances.student_id');

        return DB::table('enrollments')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->leftJoinSub($completedCounts, 'attendance_counts', 'attendance_counts.student_id', '=', 'enrollments.student_id')
            ->where('enrollments.course_offering_id', $offering->id)
            ->where(function (QueryBuilder $enrollments) use ($offering) {
                $enrollments->where('enrollments.status', 'active')
                    ->orWhere(function (QueryBuilder $dropped) use ($offering) {
                        $dropped->where('enrollments.status', 'dropped')
                            ->whereExists(function (QueryBuilder $history) use ($offering) {
                                $history->selectRaw('1')
                                    ->from('attendances as historical_attendances')
                                    ->join('class_sessions as historical_sessions', 'historical_sessions.id', '=', 'historical_attendances.class_session_id')
                                    ->whereColumn('historical_attendances.student_id', 'enrollments.student_id')
                                    ->where('historical_sessions.course_offering_id', $offering->id);
                            });
                    });
            })
            ->select([
                'students.id as student_id',
                'students.nim',
                'students.full_name',
                'enrollments.status as enrollment_status',
                'attendance_counts.present_count',
                'attendance_counts.late_count',
                'attendance_counts.excused_count',
                'attendance_counts.absent_count',
                'attendance_counts.recorded_count',
            ]);
    }

    /** @return array<string, mixed> */
    private function formatRow(object $row, int $completedSessions, float $minimumPercentage): array
    {
        $present = (int) ($row->present_count ?? 0);
        $late = (int) ($row->late_count ?? 0);
        $excused = (int) ($row->excused_count ?? 0);
        $absent = (int) ($row->absent_count ?? 0);
        $recorded = (int) ($row->recorded_count ?? 0);
        $percentage = $completedSessions > 0
            ? round(($present + $late) / $completedSessions * 100, 1)
            : null;

        return [
            'student_id' => $row->student_id,
            'nim' => $row->nim,
            'full_name' => $row->full_name,
            'enrollment_status' => $row->enrollment_status,
            'counts' => [
                'present' => $present,
                'late' => $late,
                'excused' => $excused,
                'absent' => $absent,
                'unrecorded' => max(0, $completedSessions - $recorded),
            ],
            'percentage' => $percentage,
            'below_minimum' => $percentage !== null && $percentage < $minimumPercentage,
        ];
    }

    private function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
