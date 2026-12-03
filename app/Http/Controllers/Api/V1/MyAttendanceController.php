<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\SelfCheckinRequest;
use App\Http\Resources\StudentAttendanceReportResource;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceReportService;
use App\Services\Academic\SelfCheckinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MyAttendanceController extends ApiController
{
    public function __construct(
        private readonly SelfCheckinService $checkins,
        private readonly AttendanceReportService $reports,
    ) {}

    public function checkIn(
        SelfCheckinRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): JsonResponse {
        abort_unless($class_session->course_offering_id === $course_offering->id, 404);
        $alreadyRecorded = $this->checkins->checkIn(
            $class_session,
            $request->validated('code'),
            $request->user(),
        );

        return $this->data([
            'message' => $alreadyRecorded
                ? 'Presensi Anda sudah tercatat.'
                : 'Presensi berhasil dicatat.',
            'already_recorded' => $alreadyRecorded,
        ]);
    }

    public function show(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $report = $this->reports->forStudent($course_offering, $request->user());

        return $this->data((new StudentAttendanceReportResource($report))->resolve());
    }
}
