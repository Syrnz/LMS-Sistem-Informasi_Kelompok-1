<?php

namespace App\Services\Academic;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

class ClassSessionService
{
    private const FIELDS = [
        'meeting_number',
        'title',
        'description',
        'start_at',
        'end_at',
        'attendance_open_at',
        'attendance_close_at',
        'room',
        'meeting_link',
        'attendance_mode',
    ];

    private const EDITABLE_FIELDS = [
        'meeting_number',
        'title',
        'description',
        'start_at',
        'end_at',
        'room',
        'meeting_link',
        'attendance_mode',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, ClassSession> */
    public function list(CourseOffering $offering, User $actor): Collection
    {
        Gate::forUser($actor)->authorize('viewSessions', $offering);
        $offering->loadMissing('offeringLecturers');

        return $offering->classSessions()
            ->orderBy('start_at')
            ->orderBy('meeting_number')
            ->orderBy('id')
            ->get()
            ->each(fn (ClassSession $session) => $session->setRelation('courseOffering', $offering));
    }

    public function find(CourseOffering $offering, ClassSession $session, User $actor): ClassSession
    {
        Gate::forUser($actor)->authorize('viewSessions', $offering);
        $offering->loadMissing('offeringLecturers');

        return $offering->classSessions()
            ->whereKey($session->id)
            ->firstOrFail()
            ->setRelation('courseOffering', $offering);
    }

    public function create(CourseOffering $offering, array $data, User $actor): ClassSession
    {
        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = $this->lockOffering($offering);
            $this->authorizeManage($offering, $actor);
            $this->validateValues($data);
            $this->assertMeetingNumberAvailable($offering, (int) $data['meeting_number']);

            $session = $offering->classSessions()->create(Arr::only($data, self::EDITABLE_FIELDS) + [
                'created_by' => $actor->id,
                'status' => 'scheduled',
                'attendance_code' => $data['attendance_mode'] === 'self_checkin' ? $this->generateCode() : null,
            ]);
            $this->audit->log('class_session.created', 'academic', $session, null, $this->snapshot($session), $actor->id);

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function update(CourseOffering $offering, ClassSession $session, array $data, User $actor): ClassSession
    {
        return DB::transaction(function () use ($offering, $session, $data, $actor) {
            $offering = $this->lockOffering($offering);
            $this->authorizeManage($offering, $actor);
            $session = $offering->classSessions()->lockForUpdate()->findOrFail($session->id);
            $this->assertNotFinal($session);

            $merged = array_replace($this->snapshot($session), Arr::only($data, self::EDITABLE_FIELDS));
            $this->validateValues($merged);
            $this->assertMeetingNumberAvailable($offering, (int) $merged['meeting_number'], $session->id);
            $old = $this->snapshot($session);
            $oldMode = $session->attendance_mode;
            $session->fill(Arr::only($data, self::EDITABLE_FIELDS));
            $this->applyAttendanceMode($session, $oldMode, $merged['attendance_mode']);

            $session->save();
            $this->audit->log('class_session.updated', 'academic', $session, $old, $this->snapshot($session->refresh()), $actor->id);

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function switchMode(ClassSession $session, string $mode, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $mode, $actor) {
            [$offering, $session] = $this->lockManagedSession($session, $actor);
            $this->assertNotFinal($session);

            if (! in_array($mode, ClassSession::ATTENDANCE_MODES, true)) {
                throw ValidationException::withMessages(['mode' => 'Mode presensi tidak valid.']);
            }

            if ($session->attendance_mode === $mode) {
                return $session->setRelation('courseOffering', $offering);
            }

            $old = $this->snapshot($session);
            $oldMode = $session->attendance_mode;
            $session->attendance_mode = $mode;
            $this->applyAttendanceMode($session, $oldMode, $mode);
            $session->save();
            $this->audit->log(
                'class_session.updated',
                'academic',
                $session,
                $old,
                $this->snapshot($session->refresh()),
                $actor->id,
            );

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function openAttendance(
        ClassSession $session,
        ?CarbonInterface $closeAt,
        User $actor,
    ): ClassSession {
        return DB::transaction(function () use ($session, $closeAt, $actor) {
            [$offering, $session] = $this->lockManagedSession($session, $actor);
            $this->assertNotFinal($session);

            if ($session->attendance_mode !== 'self_checkin') {
                throw ValidationException::withMessages([
                    'attendance_mode' => 'Check-in tidak dapat dibuka pada mode presensi manual.',
                ]);
            }

            if (! in_array($session->status, ['scheduled', 'open'], true)) {
                throw ValidationException::withMessages([
                    'class_session' => 'Pertemuan ini tidak dapat membuka jendela check-in.',
                ]);
            }

            $openedAt = CarbonImmutable::now();
            $closedAt = $closeAt
                ? CarbonImmutable::instance($closeAt)
                : $openedAt->addMinutes($this->positiveConfig('lms.attendance.default_window_minutes'));
            $graceMinutes = $this->nonNegativeConfig('lms.attendance.close_grace_minutes');
            $latestCloseAt = CarbonImmutable::instance($session->end_at)->addMinutes($graceMinutes);

            if ($closedAt->lessThanOrEqualTo($openedAt)) {
                throw ValidationException::withMessages([
                    'close_at' => 'Waktu penutupan check-in harus setelah waktu pembukaan.',
                ]);
            }

            if ($closedAt->greaterThan($latestCloseAt)) {
                throw ValidationException::withMessages([
                    'close_at' => 'Waktu penutupan tidak boleh melewati akhir pertemuan dan toleransi yang diizinkan.',
                ]);
            }

            $old = $this->snapshot($session);
            $session->attendance_code = filled($session->attendance_code)
                ? $session->attendance_code
                : $this->generateCode();
            $session->attendance_open_at = $openedAt;
            $session->attendance_close_at = $closedAt;
            if ($session->status === 'scheduled') {
                $session->status = 'open';
            }
            $session->save();
            $this->audit->log(
                'class_session.attendance_opened',
                'academic',
                $session,
                $old,
                $this->snapshot($session->refresh()),
                $actor->id,
            );

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function closeAttendance(ClassSession $session, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $actor) {
            [$offering, $session] = $this->lockManagedSession($session, $actor);
            $this->assertNotFinal($session);

            if ($session->attendance_mode !== 'self_checkin' || $session->status !== 'open') {
                throw ValidationException::withMessages([
                    'class_session' => 'Jendela check-in hanya dapat ditutup pada pertemuan check-in yang sedang berlangsung.',
                ]);
            }

            if ($session->attendance_open_at === null || $session->attendance_close_at === null) {
                throw ValidationException::withMessages([
                    'class_session' => 'Jendela check-in belum dibuka.',
                ]);
            }

            $now = CarbonImmutable::now();
            $closedAt = $now->lessThanOrEqualTo($session->attendance_open_at)
                ? CarbonImmutable::instance($session->attendance_open_at)->addSecond()
                : $now;
            $old = $this->snapshot($session);
            $session->attendance_close_at = $closedAt;
            $session->save();
            $this->audit->log(
                'class_session.attendance_closed',
                'academic',
                $session,
                $old,
                $this->snapshot($session->refresh()),
                $actor->id,
            );

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function regenerateCode(ClassSession $session, User $actor): ClassSession
    {
        return DB::transaction(function () use ($session, $actor) {
            [$offering, $session] = $this->lockManagedSession($session, $actor);
            $this->assertNotFinal($session);

            if ($session->attendance_mode !== 'self_checkin') {
                throw ValidationException::withMessages([
                    'attendance_mode' => 'Kode presensi hanya tersedia pada mode check-in mandiri.',
                ]);
            }

            $session->attendance_code = $this->generateCode();
            $session->save();
            $this->audit->log(
                'class_session.code_regenerated',
                'academic',
                $session,
                ['attendance_code_changed' => true],
                ['attendance_code_changed' => true],
                $actor->id,
            );

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function changeStatus(
        CourseOffering $offering,
        ClassSession $session,
        string $status,
        User $actor,
    ): ClassSession {
        return DB::transaction(function () use ($offering, $session, $status, $actor) {
            $offering = $this->lockOffering($offering);
            $this->authorizeManage($offering, $actor);
            $session = $offering->classSessions()->lockForUpdate()->findOrFail($session->id);

            if (! in_array($status, ClassSession::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Status pertemuan tidak valid.']);
            }

            if ($status === $session->status) {
                return $session->setRelation('courseOffering', $offering);
            }

            if (! $this->canTransition($session->status, $status)) {
                throw ValidationException::withMessages(['status' => 'Perubahan status pertemuan tidak sesuai alur yang diizinkan.']);
            }

            if ($session->status === 'open' && $status === 'scheduled' && $session->attendances()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Pertemuan tidak dapat dijadwalkan ulang karena presensi sudah tercatat.',
                ]);
            }

            $old = $this->snapshot($session);
            $session->update(['status' => $status]);
            $this->audit->log(
                'class_session.status_updated',
                'academic',
                $session,
                $old,
                $this->snapshot($session->refresh()),
                $actor->id,
            );

            return $session->setRelation('courseOffering', $offering);
        });
    }

    public function delete(CourseOffering $offering, ClassSession $session, User $actor): void
    {
        DB::transaction(function () use ($offering, $session, $actor) {
            $offering = $this->lockOffering($offering);
            $this->authorizeManage($offering, $actor);
            $session = $offering->classSessions()->lockForUpdate()->findOrFail($session->id);

            if ($session->attendances()->exists()) {
                throw ValidationException::withMessages([
                    'class_session' => 'Pertemuan memiliki data presensi dan tidak dapat dihapus. Batalkan pertemuan untuk mempertahankan riwayatnya.',
                ]);
            }

            $this->assertNotFinal($session);
            $old = $this->snapshot($session);
            $session->delete();
            $this->audit->log('class_session.deleted', 'academic', $session, $old, null, $actor->id);
        });
    }

    /**
     * @param  array{start_date?: string|null, end_date?: string|null}  $data
     * @return array{sessions: Collection<int, ClassSession>, created_count: int, skipped_count: int}
     */
    public function generateFromSchedules(CourseOffering $offering, array $data, User $actor): array
    {
        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = $this->lockOffering($offering);
            $this->authorizeManage($offering, $actor);
            $semester = $offering->semester()->firstOrFail();
            $start = CarbonImmutable::parse($data['start_date'] ?? $semester->start_date->toDateString())->startOfDay();
            $end = CarbonImmutable::parse($data['end_date'] ?? $semester->end_date->toDateString())->startOfDay();

            if ($start->gt($end)) {
                throw ValidationException::withMessages(['end_date' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.']);
            }

            if ($start->toDateString() < $semester->start_date->toDateString()
                || $end->toDateString() > $semester->end_date->toDateString()) {
                throw ValidationException::withMessages([
                    'start_date' => 'Rentang tanggal harus berada di dalam periode semester kelas.',
                ]);
            }

            $schedules = $offering->schedules()->orderBy('day_of_week')->orderBy('start_time')->get();

            if ($schedules->isEmpty()) {
                throw ValidationException::withMessages([
                    'schedules' => 'Kelas belum memiliki jadwal mingguan untuk dibuat menjadi pertemuan.',
                ]);
            }

            $candidates = $this->matchingScheduleSlots($start, $end, $schedules);

            if (count($candidates) > 16) {
                throw ValidationException::withMessages([
                    'end_date' => 'Maksimal 16 pertemuan dapat dibuat dalam satu permintaan. Persempit rentang tanggal.',
                ]);
            }

            $existingSlots = $offering->classSessions()
                ->whereBetween('start_at', [$start->startOfDay(), $end->endOfDay()])
                ->get(['start_at'])
                ->mapWithKeys(fn (ClassSession $session) => [$session->start_at->format('Y-m-d H:i:s') => true]);
            $meetingNumber = (int) $offering->classSessions()->max('meeting_number');
            $created = collect();
            $skipped = 0;

            foreach ($candidates as $candidate) {
                $slotKey = $candidate['start_at']->format('Y-m-d H:i:s');

                if ($existingSlots->has($slotKey)) {
                    $skipped++;

                    continue;
                }

                $meetingNumber++;
                if ($meetingNumber > 32767) {
                    throw ValidationException::withMessages([
                        'meeting_number' => 'Nomor pertemuan melebihi batas maksimum skema database.',
                    ]);
                }

                $session = $offering->classSessions()->create([
                    'meeting_number' => $meetingNumber,
                    'title' => "Pertemuan {$meetingNumber}",
                    'start_at' => $candidate['start_at'],
                    'end_at' => $candidate['end_at'],
                    'room' => $candidate['schedule']->room,
                    'meeting_link' => $candidate['schedule']->meeting_link,
                    'status' => 'scheduled',
                    'attendance_mode' => 'manual',
                    'created_by' => $actor->id,
                ]);
                $session->setRelation('courseOffering', $offering);
                $created->push($session);
                $existingSlots->put($slotKey, true);
            }

            $summary = [
                'created_count' => $created->count(),
                'skipped_count' => $skipped,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ];
            $this->audit->log('class_session.generated', 'academic', $offering, null, $summary, $actor->id);

            return [
                'sessions' => $created,
                'created_count' => $summary['created_count'],
                'skipped_count' => $skipped,
            ];
        });
    }

    /** @return array{percentage: float|null, completed_sessions: int, present: int, late: int, absent: int, excused: int, below_minimum: bool, minimum_percentage: float} */
    public function attendanceSummary(CourseOffering $offering, User $studentActor): array
    {
        $studentId = $studentActor->student?->id;
        $minimum = (float) config('lms.attendance.min_percentage', 75);
        $completedSessionIds = $offering->classSessions()->where('status', 'completed')->select('id');
        $completedCount = (clone $completedSessionIds)->count();
        $counts = $studentId
            ? Attendance::query()
                ->whereIn('class_session_id', $completedSessionIds)
                ->where('student_id', $studentId)
                ->selectRaw('status, count(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status')
            : collect();
        $present = (int) ($counts['present'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $percentage = $completedCount > 0
            ? round(($present + $late) / $completedCount * 100, 1)
            : null;

        return [
            'percentage' => $percentage,
            'completed_sessions' => $completedCount,
            'present' => $present,
            'late' => $late,
            'absent' => (int) ($counts['absent'] ?? 0),
            'excused' => (int) ($counts['excused'] ?? 0),
            'below_minimum' => $percentage !== null && $percentage < $minimum,
            'minimum_percentage' => $minimum,
        ];
    }

    private function lockOffering(CourseOffering $offering): CourseOffering
    {
        return CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
    }

    private function authorizeManage(CourseOffering $offering, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageSessions', $offering);
    }

    private function validateValues(array $data): void
    {
        if ((int) $data['meeting_number'] < 1 || (int) $data['meeting_number'] > 32767) {
            throw ValidationException::withMessages(['meeting_number' => 'Nomor pertemuan harus antara 1 dan 32767.']);
        }

        if (! in_array($data['attendance_mode'], ClassSession::ATTENDANCE_MODES, true)) {
            throw ValidationException::withMessages(['attendance_mode' => 'Mode presensi tidak valid.']);
        }

        $start = CarbonImmutable::parse($data['start_at']);
        $end = CarbonImmutable::parse($data['end_at']);
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['end_at' => 'Waktu selesai harus setelah waktu mulai.']);
        }

        $open = filled($data['attendance_open_at'] ?? null)
            ? CarbonImmutable::parse($data['attendance_open_at'])
            : null;
        $close = filled($data['attendance_close_at'] ?? null)
            ? CarbonImmutable::parse($data['attendance_close_at'])
            : null;

        if (($open === null) !== ($close === null) || ($open && $close && $close->lessThanOrEqualTo($open))) {
            throw ValidationException::withMessages([
                'attendance_close_at' => 'Waktu penutupan presensi harus setelah waktu pembukaan. Isi kedua waktu atau kosongkan keduanya.',
            ]);
        }

    }

    private function assertMeetingNumberAvailable(CourseOffering $offering, int $meetingNumber, ?string $exceptId = null): void
    {
        $exists = $offering->classSessions()
            ->where('meeting_number', $meetingNumber)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'meeting_number' => 'Nomor pertemuan tersebut sudah digunakan pada kelas ini.',
            ]);
        }
    }

    private function assertNotFinal(ClassSession $session): void
    {
        if (in_array($session->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages([
                'class_session' => 'Pertemuan selesai atau dibatalkan bersifat final dan tidak dapat diubah.',
            ]);
        }
    }

    private function canTransition(string $from, string $to): bool
    {
        return match ($from) {
            'scheduled' => in_array($to, ['open', 'cancelled'], true),
            'open' => in_array($to, ['scheduled', 'completed', 'cancelled'], true),
            default => false,
        };
    }

    /**
     * @param  Collection<int, OfferingSchedule>  $schedules
     * @return array<int, array{schedule: OfferingSchedule, start_at: CarbonImmutable, end_at: CarbonImmutable}>
     */
    private function matchingScheduleSlots(
        CarbonImmutable $start,
        CarbonImmutable $end,
        Collection $schedules,
    ): array {
        $slots = [];

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            foreach ($schedules as $schedule) {
                if ($date->dayOfWeekIso !== $schedule->day_of_week) {
                    continue;
                }

                $slotStart = CarbonImmutable::parse($date->toDateString().' '.$schedule->start_time);
                $slotEnd = CarbonImmutable::parse($date->toDateString().' '.$schedule->end_time);
                $slots[] = [
                    'schedule' => $schedule,
                    'start_at' => $slotStart,
                    'end_at' => $slotEnd,
                ];
            }
        }

        return $slots;
    }

    private function generateCode(): string
    {
        $length = (int) config('lms.attendance.code_length', 6);
        $alphabet = (string) config('lms.attendance.code_alphabet', 'ABCDEFGHJKMNPQRSTUVWXYZ23456789');

        if ($length < 1 || $length > 12
            || preg_match('/^[A-HJ-KM-NP-Z2-9]+$/', $alphabet) !== 1
            || count(array_unique(str_split($alphabet))) !== strlen($alphabet)) {
            throw new LogicException('Konfigurasi kode check-in harus memakai 1–12 karakter dan alfabet unik tanpa karakter ambigu.');
        }

        $code = '';
        for ($index = 0; $index < $length; $index++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    private function applyAttendanceMode(ClassSession $session, string $oldMode, string $newMode): void
    {
        if ($newMode === 'self_checkin') {
            if ($oldMode !== 'self_checkin' || blank($session->attendance_code)) {
                $session->attendance_code = $this->generateCode();
            }

            return;
        }

        $session->attendance_code = null;
        $session->attendance_open_at = null;
        $session->attendance_close_at = null;
    }

    /** @return array{0: CourseOffering, 1: ClassSession} */
    private function lockManagedSession(ClassSession $session, User $actor): array
    {
        $offering = CourseOffering::query()->lockForUpdate()->findOrFail($session->course_offering_id);
        $this->authorizeManage($offering, $actor);
        $session = $offering->classSessions()->lockForUpdate()->findOrFail($session->id);

        return [$offering, $session];
    }

    private function positiveConfig(string $key): int
    {
        $value = (int) config($key, 1);
        if ($value < 1) {
            throw new LogicException("Konfigurasi {$key} harus lebih besar dari nol.");
        }

        return $value;
    }

    private function nonNegativeConfig(string $key): int
    {
        $value = (int) config($key, 0);
        if ($value < 0) {
            throw new LogicException("Konfigurasi {$key} tidak boleh negatif.");
        }

        return $value;
    }

    private function snapshot(ClassSession $session): array
    {
        return Arr::only($session->getAttributes(), [
            ...self::FIELDS,
            'course_offering_id',
            'status',
        ]);
    }
}
