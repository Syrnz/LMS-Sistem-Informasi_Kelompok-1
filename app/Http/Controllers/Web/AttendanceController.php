<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\OpenAttendanceRequest;
use App\Http\Requests\Academic\RecordAttendanceRequest;
use App\Http\Requests\Academic\UpdateAttendanceModeRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceService;
use App\Services\Academic\ClassSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ClassSessionService $sessions,
    ) {}

    public function show(Request $request, CourseOffering $course_offering, ClassSession $class_session): View
    {
        Gate::authorize('manageSessions', $course_offering);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'min:2', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $routePrefix = $request->routeIs('admin.course-offerings.sessions.attendance.*')
            ? 'admin.course-offerings.sessions.attendance'
            : 'my-classes.sessions.attendance';
        $sessionRoutePrefix = $routePrefix === 'admin.course-offerings.sessions.attendance'
            ? 'admin.course-offerings.sessions'
            : 'my-classes.sessions';

        return view('academic.attendance.index', [
            'title' => 'Presensi Pertemuan',
            'item' => $course_offering,
            'session' => $class_session,
            'roster' => $this->attendance->rosterFor($class_session, $filters, $request->user()),
            'summary' => $this->attendance->summaryForSession($class_session, $request->user()),
            'filters' => $filters,
            'attendanceRoutePrefix' => $routePrefix,
            'sessionRoutePrefix' => $sessionRoutePrefix,
        ]);
    }

    public function update(
        RecordAttendanceRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $recorded = $this->attendance->record(
            $class_session,
            $request->validated('entries'),
            $request->user(),
        );

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', "Presensi berhasil disimpan untuk {$recorded} peserta.");
    }

    public function markAllPresent(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $recorded = $this->attendance->markAllPresent($class_session, $request->user());

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', "{$recorded} peserta yang belum tercatat ditandai hadir.");
    }

    public function open(
        OpenAttendanceRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $data = $request->validated();
        $closeAt = isset($data['close_at'])
            ? CarbonImmutable::parse($data['close_at'])
            : (isset($data['duration_minutes'])
                ? CarbonImmutable::now()->addMinutes((int) $data['duration_minutes'])
                : null);
        $this->sessions->openAttendance($class_session, $closeAt, $request->user());

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', 'Jendela check-in berhasil dibuka.');
    }

    public function close(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $this->sessions->closeAttendance($class_session, $request->user());

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', 'Jendela check-in berhasil ditutup.');
    }

    public function regenerateCode(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $this->sessions->regenerateCode($class_session, $request->user());

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', 'Kode check-in berhasil diganti.');
    }

    public function updateMode(
        UpdateAttendanceModeRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $this->sessions->switchMode(
            $class_session,
            $request->validated('mode'),
            $request->user(),
        );

        return $this->attendancePage($request, $course_offering, $class_session)
            ->with('status', 'Mode presensi berhasil diperbarui.');
    }

    public function checkinCount(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): JsonResponse {
        abort_unless($class_session->course_offering_id === $course_offering->id, 404);

        return response()->json($this->attendance->checkinCount($class_session, $request->user()));
    }

    private function attendancePage(
        Request $request,
        CourseOffering $offering,
        ClassSession $session,
    ): RedirectResponse {
        $name = $request->routeIs('admin.course-offerings.sessions.attendance.*')
            ? 'admin.course-offerings.sessions.attendance.show'
            : 'my-classes.sessions.attendance.show';

        return redirect()->route($name, [
            'course_offering' => $offering,
            'class_session' => $session,
            ...$request->only(['q', 'page']),
        ]);
    }
}
