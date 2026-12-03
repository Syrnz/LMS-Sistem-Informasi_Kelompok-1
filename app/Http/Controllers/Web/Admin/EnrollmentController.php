<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\BulkUpdateEnrollmentRequest;
use App\Http\Requests\Academic\StoreEnrollmentRequest;
use App\Http\Requests\Academic\UpdateEnrollmentRequest;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Academic\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function available(CourseOffering $course_offering, Request $request): JsonResponse
    {
        if (is_string($request->query('q'))) {
            $request->merge(['q' => trim($request->query('q'))]);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'min:2', 'max:100'],
            'entry_year' => ['nullable', 'integer', 'between:1900,2100'],
            'study_program_id' => ['nullable', 'uuid', 'exists:study_programs,id'],
            'all_programs' => ['sometimes', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $students = $this->enrollments->availableStudents($course_offering, $request->user(), $filters);

        return response()->json([
            'data' => $students->getCollection()->map(fn (Student $student) => [
                'id' => $student->id,
                'nim' => $student->nim,
                'full_name' => $student->full_name,
                'entry_year' => $student->entry_year,
                'study_program' => $student->studyProgram->code,
            ])->values(),
            'meta' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'per_page' => $students->perPage(),
                'total' => $students->total(),
            ],
        ]);
    }

    public function preview(Request $request, CourseOffering $course_offering): JsonResponse
    {
        $data = $request->validate([
            'nims' => ['required', 'string', 'max:10000'],
            'all_programs' => ['sometimes', 'boolean'],
        ]);

        return response()->json($this->enrollments->previewByNims(
            $course_offering,
            $data['nims'],
            $request->user(),
            (bool) ($data['all_programs'] ?? false),
        ));
    }

    public function store(StoreEnrollmentRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->enrollments->enrollStudents($course_offering, $request->validated('student_ids'), $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Pendaftaran mahasiswa berhasil diproses.');
    }

    public function bulkUpdate(BulkUpdateEnrollmentRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $updated = $this->enrollments->updateStatuses(
            $course_offering,
            $request->validated('enrollment_ids'),
            $request->validated('status'),
            $request->user(),
        );

        return redirect()->route('admin.course-offerings.show', $course_offering)
            ->with('status', 'Status '.$updated->count().' enrollment berhasil diperbarui.');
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
