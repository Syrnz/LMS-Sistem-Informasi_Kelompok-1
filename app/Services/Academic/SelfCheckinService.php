<?php

namespace App\Services\Academic;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SelfCheckinService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return bool True when this student already had a recorded attendance.
     */
    public function checkIn(ClassSession $session, string $code, User $student): bool
    {
        return DB::transaction(function () use ($session, $code, $student) {
            if (! $student->hasRole('mahasiswa') || $student->student === null) {
                throw new AuthorizationException('Hanya mahasiswa yang dapat melakukan check-in.');
            }

            $offering = CourseOffering::query()
                ->lockForUpdate()
                ->findOrFail($session->course_offering_id);
            $session = $offering->classSessions()
                ->lockForUpdate()
                ->findOrFail($session->id);

            if ($offering->status !== 'active') {
                throw ValidationException::withMessages([
                    'class_session' => 'Check-in hanya tersedia saat kelas berstatus aktif.',
                ]);
            }

            $enrollment = Enrollment::query()
                ->where('course_offering_id', $offering->id)
                ->where('student_id', $student->student->id)
                ->lockForUpdate()
                ->first();

            if ($enrollment === null || $enrollment->status !== 'active') {
                throw new AuthorizationException('Anda bukan peserta aktif pada kelas ini.');
            }

            if ($session->attendance_mode !== 'self_checkin') {
                throw ValidationException::withMessages([
                    'class_session' => 'Pertemuan ini tidak menggunakan check-in mandiri.',
                ]);
            }

            if ($session->status !== 'open') {
                $message = $session->status === 'scheduled'
                    ? 'Presensi belum dibuka.'
                    : 'Presensi sudah ditutup.';
                throw ValidationException::withMessages(['class_session' => $message]);
            }

            $now = CarbonImmutable::now();
            if ($session->attendance_open_at === null
                || $session->attendance_close_at === null
                || $now->lessThan($session->attendance_open_at)) {
                throw ValidationException::withMessages(['class_session' => 'Presensi belum dibuka.']);
            }

            if ($now->greaterThan($session->attendance_close_at)) {
                throw ValidationException::withMessages(['class_session' => 'Presensi sudah ditutup.']);
            }

            $normalizedCode = mb_strtoupper(trim($code));
            if (! hash_equals((string) $session->attendance_code, $normalizedCode)) {
                throw ValidationException::withMessages(['code' => 'Kode presensi tidak sesuai.']);
            }

            if ($session->attendances()->where('student_id', $student->student->id)->exists()) {
                return true;
            }

            $attendance = $session->attendances()->create([
                'student_id' => $student->student->id,
                'status' => 'present',
                'check_in_at' => $now,
                'recorded_by' => $student->id,
            ]);
            $this->audit->log(
                'attendance.self_checkin',
                'academic',
                $attendance,
                null,
                [
                    'class_session_id' => $session->id,
                    'student_id' => $student->student->id,
                    'status' => $attendance->status,
                    'check_in_at' => $attendance->check_in_at?->toISOString(),
                ],
                $student->id,
            );

            return false;
        });
    }
}
