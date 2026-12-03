<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\SelfCheckinRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceReportService;
use App\Services\Academic\SelfCheckinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MyAttendanceController extends Controller
{
    public function __construct(
        private readonly SelfCheckinService $checkins,
        private readonly AttendanceReportService $reports,
    ) {}

    public function checkIn(
        SelfCheckinRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        abort_unless($class_session->course_offering_id === $course_offering->id, 404);
        $alreadyRecorded = $this->checkins->checkIn(
            $class_session,
            $request->validated('code'),
            $request->user(),
        );

        return back()->with(
            'status',
            $alreadyRecorded ? 'Presensi Anda sudah tercatat.' : 'Presensi berhasil dicatat.',
        );
    }

    public function show(
        CourseOffering $course_offering,
        Request $request,
    ): View {
        $course_offering->loadMissing(['course.studyProgram', 'semester.academicYear']);

        return view('my-classes.attendance', [
            'title' => 'Riwayat Presensi',
            'item' => $course_offering,
            'report' => $this->reports->forStudent($course_offering, $request->user()),
        ]);
    }
}
