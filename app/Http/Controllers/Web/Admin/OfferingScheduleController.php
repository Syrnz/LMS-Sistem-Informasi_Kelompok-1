<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\OfferingScheduleRequest;
use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Services\Academic\OfferingScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OfferingScheduleController extends Controller
{
    public function __construct(private readonly OfferingScheduleService $schedules) {}

    public function store(OfferingScheduleRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->schedules->create($course_offering, $request->validated(), $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Jadwal mingguan ditambahkan.');
    }

    public function update(
        OfferingScheduleRequest $request,
        CourseOffering $course_offering,
        OfferingSchedule $offering_schedule,
    ): RedirectResponse {
        $this->schedules->update($course_offering, $offering_schedule, $request->validated(), $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Jadwal mingguan diperbarui.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, OfferingSchedule $offering_schedule): RedirectResponse
    {
        $this->schedules->delete($course_offering, $offering_schedule, $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Jadwal mingguan dihapus.');
    }
}
