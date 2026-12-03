<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\RecordAttendanceRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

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
