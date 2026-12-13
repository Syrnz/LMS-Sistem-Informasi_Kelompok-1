<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\User;
use App\Services\Reports\MetricDefinitions;
use App\Services\Reports\OfferingMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data hub /presensi untuk mahasiswa dan dosen. Kelas yang tampil memakai definisi "kelas saya"
 * (MyClassService); kehadiran memakai definisi laporan (hadir + terlambat dibagi pertemuan selesai).
 * Setiap bagian berupa beberapa query GROUP BY, tanpa query per kelas.
 */
class AttendanceHubService
{
    public function __construct(
        private readonly MyClassService $classes,
        private readonly OfferingMetrics $metrics,
    ) {}

    /**
     * @return array{mode: string, classes: array<int, array<string, mixed>>}
     */
    public function forUser(User $user): array
    {
        $offerings = $this->classes->activeOfferings($user)
            ->with('course:id,code,name')
            ->get(['course_offerings.id', 'course_offerings.course_id', 'course_offerings.class_code'])
            ->sortBy(fn (CourseOffering $offering): string => $offering->course->code.'|'.$offering->class_code)
            ->values();
        $ids = $offerings->pluck('id')->all();

        if ($user->hasRole('dosen') && $user->lecturer !== null) {
            return ['mode' => 'lecturer', 'classes' => $ids === [] ? [] : $this->lecturerRows($offerings, $ids, $user)];
        }

        return ['mode' => 'student', 'classes' => $ids === [] ? [] : $this->studentRows($offerings, $ids, $user)];
    }

    /**
     * @param  Collection<int, CourseOffering>  $offerings
     * @param  array<int, string>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function studentRows(Collection $offerings, array $ids, User $user): array
    {
        $completed = $this->completedSessionCounts($ids);
        $counts = [];

        foreach (DB::table('attendances')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
            ->whereIn('class_sessions.course_offering_id', $ids)
            ->where('class_sessions.status', MetricDefinitions::COUNTED_SESSION_STATUS)
            ->where('attendances.student_id', $user->student?->id)
            ->select('class_sessions.course_offering_id', 'attendances.status')
            ->selectRaw('COUNT(*) AS status_count')
            ->groupBy('class_sessions.course_offering_id', 'attendances.status')
            ->get() as $row) {
            $counts[$row->course_offering_id][$row->status] = (int) $row->status_count;
        }

        $upcoming = $this->upcomingSessions($ids);

        return $offerings->map(function (CourseOffering $offering) use ($completed, $counts, $upcoming): array {
            $perStatus = ($counts[$offering->id] ?? []) + ['present' => 0, 'late' => 0, 'excused' => 0, 'absent' => 0];
            $total = $completed[$offering->id] ?? 0;
            $sessions = $upcoming[$offering->id] ?? collect();
            $open = $sessions->first(fn (object $session): bool => $this->isAttendanceOpen($session));
            $next = $sessions->first(fn (object $session): bool => $session->status === 'scheduled');

            return [
                'offering_id' => $offering->id,
                'offering' => $offering,
                'course_code' => $offering->course->code,
                'course_name' => $offering->course->name,
                'class_code' => $offering->class_code,
                'completed_sessions' => $total,
                'counts' => $perStatus,
                'percentage' => MetricDefinitions::percentage($perStatus['present'] + $perStatus['late'], $total),
                'open_session' => $open ? $this->sessionSummary($open) : null,
                'next_session' => $next ? $this->sessionSummary($next) : null,
            ];
        })->all();
    }

    /**
     * @param  Collection<int, CourseOffering>  $offerings
     * @param  array<int, string>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function lecturerRows(Collection $offerings, array $ids, User $user): array
    {
        $roles = DB::table('offering_lecturers')
            ->whereIn('course_offering_id', $ids)
            ->where('lecturer_id', $user->lecturer?->id)
            ->pluck('teaching_role', 'course_offering_id');

        $todayStart = CarbonImmutable::now('Asia/Jakarta')->startOfDay()->utc();
        $todayEnd = $todayStart->addDay();

        $today = DB::table('class_sessions')
            ->whereIn('course_offering_id', $ids)
            ->where('status', '<>', 'cancelled')
            ->where('start_at', '>=', $todayStart)
            ->where('start_at', '<', $todayEnd)
            ->orderBy('start_at')
            ->orderBy('meeting_number')
            ->get(['id', 'course_offering_id', 'meeting_number', 'title', 'start_at', 'status'])
            ->groupBy('course_offering_id');

        $unfilled = DB::table('class_sessions')
            ->whereIn('class_sessions.course_offering_id', $ids)
            ->where('class_sessions.status', '<>', 'cancelled')
            ->where('class_sessions.start_at', '<', $todayStart)
            ->whereNotExists(fn ($attendances) => $attendances
                ->selectRaw('1')
                ->from('attendances')
                ->whereColumn('attendances.class_session_id', 'class_sessions.id'))
            ->select('class_sessions.course_offering_id')
            ->selectRaw('COUNT(*) AS unfilled_count')
            ->groupBy('class_sessions.course_offering_id')
            ->pluck('unfilled_count', 'course_offering_id');

        $metrics = $this->metrics->forOfferings($ids);

        return $offerings->map(function (CourseOffering $offering) use ($roles, $today, $unfilled, $metrics): array {
            $metric = $metrics[$offering->id] ?? $this->metrics->empty();
            $role = $roles[$offering->id] ?? null;

            return [
                'offering_id' => $offering->id,
                'offering' => $offering,
                'course_code' => $offering->course->code,
                'course_name' => $offering->course->name,
                'class_code' => $offering->class_code,
                'teaching_role' => $role,
                'can_manage' => in_array($role, MetricDefinitions::GRADING_TEACHING_ROLES, true),
                'today_sessions' => ($today[$offering->id] ?? collect())
                    ->map(fn (object $session): array => $this->sessionSummary($session))->all(),
                'unfilled_sessions' => (int) ($unfilled[$offering->id] ?? 0),
                'average_attendance' => MetricDefinitions::percentage(
                    $metric['attended'],
                    $metric['participants'] * $metric['completed_sessions'],
                ),
            ];
        })->all();
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, int>
     */
    private function completedSessionCounts(array $ids): array
    {
        return DB::table('class_sessions')
            ->whereIn('course_offering_id', $ids)
            ->where('status', MetricDefinitions::COUNTED_SESSION_STATUS)
            ->select('course_offering_id')
            ->selectRaw('COUNT(*) AS session_count')
            ->groupBy('course_offering_id')
            ->pluck('session_count', 'course_offering_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * Pertemuan yang sedang dibuka atau masih akan datang, terurut waktu, per kelas.
     *
     * @param  array<int, string>  $ids
     * @return Collection<string, Collection<int, object>>
     */
    private function upcomingSessions(array $ids): Collection
    {
        $now = CarbonImmutable::now('UTC');

        return DB::table('class_sessions')
            ->whereIn('course_offering_id', $ids)
            ->where(fn ($sessions) => $sessions
                ->where('status', 'open')
                ->orWhere(fn ($future) => $future->where('status', 'scheduled')->where('start_at', '>=', $now)))
            ->orderBy('start_at')
            ->orderBy('meeting_number')
            ->get([
                'id', 'course_offering_id', 'meeting_number', 'title', 'start_at', 'status',
                'attendance_mode', 'attendance_open_at', 'attendance_close_at',
            ])
            ->groupBy('course_offering_id');
    }

    /** Presensi dianggap sedang dibuka bila sesi open dan (bukan check-in mandiri atau jendelanya aktif). */
    private function isAttendanceOpen(object $session): bool
    {
        if ($session->status !== 'open') {
            return false;
        }

        if ($session->attendance_mode !== 'self_checkin') {
            return true;
        }

        if ($session->attendance_open_at === null || $session->attendance_close_at === null) {
            return false;
        }

        $now = CarbonImmutable::now('UTC');

        return $now->greaterThanOrEqualTo(CarbonImmutable::parse($session->attendance_open_at, 'UTC'))
            && $now->lessThanOrEqualTo(CarbonImmutable::parse($session->attendance_close_at, 'UTC'));
    }

    /** @return array{id: string, meeting_number: int, title: ?string, start_at: string, status: string} */
    private function sessionSummary(object $session): array
    {
        return [
            'id' => $session->id,
            'meeting_number' => (int) $session->meeting_number,
            'title' => $session->title,
            'start_at' => CarbonImmutable::parse($session->start_at, 'UTC')->timezone('Asia/Jakarta')->toIso8601String(),
            'status' => $session->status,
        ];
    }
}
