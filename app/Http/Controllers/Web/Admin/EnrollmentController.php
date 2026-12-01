<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\StoreEnrollmentRequest;
use App\Http\Requests\Academic\UpdateEnrollmentRequest;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Services\Academic\EnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function store(StoreEnrollmentRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->enrollments->enrollStudents($course_offering, $request->validated('student_ids'), $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Pendaftaran mahasiswa berhasil diproses.');
    }

    public function update(
        UpdateEnrollmentRequest $request,
        CourseOffering $course_offering,
        Enrollment $enrollment,
    ): RedirectResponse {
        $this->enrollments->updateStatus(
            $course_offering,
            $enrollment,
            $request->validated('status'),
            $request->user(),
        );

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Status enrollment diperbarui.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, Enrollment $enrollment): RedirectResponse
    {
        $this->enrollments->delete($course_offering, $enrollment, $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Enrollment dihapus.');
    }
}
