<?php

namespace App\Services\Academic;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    private const MAX_ENTRIES = 200;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Enrollment>
     */
    public function rosterFor(ClassSession $session, array $filters, User $actor): LengthAwarePaginator
    {
        $offering = $this->authorizedOffering($session, $actor);
        $query = Enrollment::query()
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->select('enrollments.*')
            ->where('enrollments.course_offering_id', $offering->id)
            ->where('enrollments.status', 'active')
            ->with(['student.attendances' => fn ($attendances) => $attendances
                ->where('class_session_id', $session->id)]);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari peserta.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn (Builder $students) => $students
                ->whereRaw('lower(students.nim) like ?', [$like])
                ->orWhereRaw('lower(students.full_name) like ?', [$like]));
        }

        return $query
            ->orderBy('students.nim')
            ->orderBy('students.full_name')
            ->orderBy('enrollments.id')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? 20))),
                ['enrollments.*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();
    }

    /**
     * @param  array<int, array{student_id?: mixed, status?: mixed, note?: mixed}>  $entries
     */
    public function record(ClassSession $session, array $entries, User $actor): int
    {
        return DB::transaction(function () use ($session, $entries, $actor) {
            [$offering, $session] = $this->lockSessionForManagement($session, $actor);
            $this->assertNotCancelled($session);
            $this->validateEntries($entries);

            $studentIds = array_column($entries, 'student_id');
            $activeStudents = Enrollment::query()
                ->where('course_offering_id', $offering->id)
                ->where('status', 'active')
                ->whereIn('student_id', $studentIds)
                ->lockForUpdate()
                ->get(['student_id'])
                ->keyBy('student_id');
            $rowErrors = [];
            $line = 1;

            foreach ($entries as $index => $entry) {
                if (! $activeStudents->has($entry['student_id'])) {
                    $rowErrors["entries.{$index}.student_id"][] = "Baris {$line}: mahasiswa bukan peserta aktif pada kelas ini.";
                }

                $line++;
            }

            if ($rowErrors !== []) {
                throw ValidationException::withMessages($rowErrors);
            }

            $existing = $session->attendances()
                ->whereIn('student_id', $studentIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('student_id');
            $changed = 0;

            foreach ($entries as $index => $entry) {
                $attendance = $existing->get($entry['student_id']);
                $old = $attendance ? $this->snapshot($attendance) : null;
                $note = array_key_exists('note', $entry)
                    ? $entry['note']
                    : $attendance?->notes;

                if ($attendance
                    && $attendance->status === $entry['status']
                    && $attendance->notes === $note) {
                    continue;
                }

                if ($attendance === null) {
                    $attendance = $session->attendances()->make([
                        'student_id' => $entry['student_id'],
                        'status' => $entry['status'],
                        'notes' => $note,
                        'recorded_by' => $actor->id,
                    ]);
                } else {
                    $attendance->fill([
                        'status' => $entry['status'],
                        'notes' => $note,
                        'recorded_by' => $actor->id,
                    ]);
                }

                $attendance->save();
                $this->audit->log(
                    $old === null ? 'attendance.recorded' : 'attendance.corrected',
                    'academic',
                    $attendance,
                    $old,
                    $this->snapshot($attendance),
                    $actor->id,
                );
                $changed++;
            }

            return $changed;
        });
    }

    public function markAllPresent(ClassSession $session, User $actor): int
    {
        return DB::transaction(function () use ($session, $actor) {
            [$offering, $session] = $this->lockSessionForManagement($session, $actor);
            $this->assertNotCancelled($session);

            $studentIds = Enrollment::query()
                ->where('course_offering_id', $offering->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->pluck('student_id');
            $existing = $session->attendances()
                ->whereIn('student_id', $studentIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('student_id');
            $recorded = 0;

            foreach ($studentIds as $studentId) {
                if ($existing->has($studentId)) {
                    continue;
                }

                $attendance = $session->attendances()->create([
                    'student_id' => $studentId,
                    'status' => 'present',
                    'recorded_by' => $actor->id,
                ]);
                $this->audit->log(
                    'attendance.recorded',
                    'academic',
                    $attendance,
                    null,
                    $this->snapshot($attendance),
                    $actor->id,
                );
                $recorded++;
            }

            return $recorded;
        });
    }

    /** @return array{present: int, late: int, excused: int, absent: int, unrecorded: int, total: int} */
    public function summaryForSession(ClassSession $session, User $actor): array
    {
        $offering = $this->authorizedOffering($session, $actor);
        $activeStudentIds = Enrollment::query()
            ->where('course_offering_id', $offering->id)
            ->where('status', 'active')
            ->select('student_id');
        $total = (clone $activeStudentIds)->count();
        $counts = $session->attendances()
            ->whereIn('student_id', $activeStudentIds)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);

        return [
            'present' => $present,
            'late' => $late,
            'excused' => $excused,
            'absent' => $absent,
            'unrecorded' => max(0, $total - $present - $late - $excused - $absent),
            'total' => $total,
        ];
    }

    /** @return array{recorded: int, total: int} */
    public function checkinCount(ClassSession $session, User $actor): array
    {
        $offering = $this->authorizedOffering($session, $actor);

        return [
            'recorded' => $session->attendances()->whereNotNull('check_in_at')->count(),
            'total' => Enrollment::query()
                ->where('course_offering_id', $offering->id)
                ->where('status', 'active')
                ->count(),
        ];
    }

    /**
     * @param  array<int, array{student_id?: mixed, status?: mixed, note?: mixed}>  $entries
     */
    private function validateEntries(array $entries): void
    {
        if ($entries === [] || count($entries) > self::MAX_ENTRIES) {
            throw ValidationException::withMessages([
                'entries' => 'Pilih 1 sampai '.self::MAX_ENTRIES.' peserta untuk dicatat.',
            ]);
        }

        $errors = [];
        $seen = [];
        $line = 1;

        foreach ($entries as $index => $entry) {
            if (! is_array($entry)) {
                $errors["entries.{$index}"][] = "Baris {$line}: data presensi tidak valid.";
                $line++;

                continue;
            }

            $studentId = $entry['student_id'] ?? null;
            if (! is_string($studentId) || ! Str::isUuid($studentId)) {
                $errors["entries.{$index}.student_id"][] = "Baris {$line}: identitas mahasiswa tidak valid.";
            } elseif (isset($seen[$studentId])) {
                $errors["entries.{$index}.student_id"][] = "Baris {$line}: mahasiswa tercantum lebih dari sekali.";
            } else {
                $seen[$studentId] = true;
            }

            if (! in_array($entry['status'] ?? null, Attendance::STATUSES, true)) {
                $errors["entries.{$index}.status"][] = "Baris {$line}: status presensi tidak valid.";
            }

            if (array_key_exists('note', $entry)
                && $entry['note'] !== null
                && (! is_string($entry['note']) || mb_strlen($entry['note']) > 5000)) {
                $errors["entries.{$index}.note"][] = "Baris {$line}: catatan harus berupa teks maksimal 5000 karakter.";
            }

            $line++;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array{0: CourseOffering, 1: ClassSession} */
    private function lockSessionForManagement(ClassSession $session, User $actor): array
    {
        $offering = CourseOffering::query()->lockForUpdate()->findOrFail($session->course_offering_id);
        Gate::forUser($actor)->authorize('manageSessions', $offering);
        $session = $offering->classSessions()->lockForUpdate()->findOrFail($session->id);

        return [$offering, $session];
    }

    private function authorizedOffering(ClassSession $session, User $actor): CourseOffering
    {
        $offering = CourseOffering::query()
            ->with('offeringLecturers')
            ->findOrFail($session->course_offering_id);
        Gate::forUser($actor)->authorize('manageSessions', $offering);

        return $offering;
    }

    private function assertNotCancelled(ClassSession $session): void
    {
        if ($session->status === 'cancelled') {
            throw ValidationException::withMessages([
                'class_session' => 'Presensi tidak dapat dicatat pada pertemuan yang dibatalkan.',
            ]);
        }
    }

    private function snapshot(Attendance $attendance): array
    {
        return Arr::only($attendance->getAttributes(), [
            'class_session_id',
            'student_id',
            'status',
            'check_in_at',
            'notes',
            'recorded_by',
        ]);
    }
}
