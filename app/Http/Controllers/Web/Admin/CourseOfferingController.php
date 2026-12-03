<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\CourseOfferingRequest;
use App\Http\Requests\Academic\OfferingLecturerRequest;
use App\Models\CourseOffering;
use App\Models\OfferingLecturer;
use App\Models\StudyProgram;
use App\Services\Academic\ClassSessionService;
use App\Services\Academic\CourseOfferingService;
use App\Services\Academic\EnrollmentService;
use App\Services\Academic\OfferingScheduleService;
use App\Services\Learning\AssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourseOfferingController extends Controller
{
    public function __construct(
        private readonly CourseOfferingService $offerings,
        private readonly ClassSessionService $classSessions,
        private readonly OfferingScheduleService $schedules,
        private readonly EnrollmentService $enrollments,
        private readonly AssignmentService $assignments,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'completed', 'cancelled'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return view('admin.course-offerings.index', [
            'title' => 'Kelas Perkuliahan',
            'items' => $this->offerings->paginate($filters, $request->user(), (int) ($filters['per_page'] ?? 15)),
            'filters' => $filters,
            'semesters' => $this->offerings->semesters(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.course-offerings.form', [
            'title' => 'Tambah Kelas Perkuliahan',
            'item' => null,
            'courses' => $this->offerings->courses($request->user()),
            'semesters' => $this->offerings->semesters(),
        ]);
    }

    public function store(CourseOfferingRequest $request): RedirectResponse
    {
        $offering = $this->offerings->create($request->validated(), $request->user());

        return redirect()->route('admin.course-offerings.show', $offering)->with('status', 'Kelas perkuliahan berhasil dibuat.');
    }

    public function show(Request $request, CourseOffering $course_offering): View
    {
        $this->offerings->ensureAccess($course_offering, $request->user());
        $course_offering->load(['course.studyProgram', 'semester.academicYear', 'offeringLecturers.lecturer']);
        $enrollmentFilters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'dropped', 'completed'])],
            'assignments_page' => ['nullable', 'integer', 'min:1'],
        ]);
        $studyProgramQuery = StudyProgram::query()->orderBy('code');

        if (! $request->user()->hasRole('super_admin')) {
            $studyProgramQuery->whereIn('id', $request->user()->managedStudyProgramIds());
        }

        $schedules = $this->schedules->list($course_offering, $request->user());
        $sessions = $this->classSessions->list($course_offering, $request->user());

        return view('admin.course-offerings.show', [
            'title' => 'Detail Kelas Perkuliahan',
            'item' => $course_offering,
            'sessions' => $sessions,
            'canManageSessions' => $request->user()->can('manageSessions', $course_offering),
            'sessionRoutePrefix' => 'admin.course-offerings.sessions',
            'sessionScheduleDays' => $schedules->pluck('day_of_week')->unique()->values(),
            'nextMeetingNumber' => ((int) $sessions->max('meeting_number')) + 1,
            'lecturers' => $this->offerings->lecturers($request->user()),
            'schedules' => $schedules,
            'enrollments' => $this->enrollments->paginate($course_offering, $enrollmentFilters, $request->user()),
            'activeEnrollmentCount' => $this->enrollments->activeCount($course_offering, $request->user()),
            'studyPrograms' => $studyProgramQuery->get(['id', 'code', 'name']),
            'canExpandStudyPrograms' => $request->user()->hasAnyRole(['super_admin', 'admin_prodi']),
            'enrollmentFilters' => $enrollmentFilters,
            'assignments' => $this->assignments->paginateForOffering(
                $course_offering,
                ['assignments_page' => $enrollmentFilters['assignments_page'] ?? 1],
                $request->user(),
                pageName: 'assignments_page',
            ),
            'assignmentSections' => $course_offering->sections()->orderBy('position')->get(),
            'assignmentRoutePrefix' => 'admin.course-offerings.assignments',
            'canManageAssignments' => $request->user()->can('manageAssignments', $course_offering),
            'canViewSubmissions' => $request->user()->can('viewSubmissions', $course_offering),
            'submissionRoutePrefix' => 'admin.course-offerings.submissions',
        ]);
    }

    public function edit(Request $request, CourseOffering $course_offering): View
    {
        $this->offerings->ensureAccess($course_offering, $request->user());

        return view('admin.course-offerings.form', [
            'title' => 'Ubah Kelas Perkuliahan',
            'item' => $course_offering,
            'courses' => $this->offerings->courses($request->user()),
            'semesters' => $this->offerings->semesters(),
        ]);
    }

    public function update(CourseOfferingRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->offerings->update($course_offering, $request->validated(), $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Perubahan kelas disimpan.');
    }

    public function destroy(Request $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->offerings->delete($course_offering, $request->user());

        return redirect()->route('admin.course-offerings.index')->with('status', 'Kelas perkuliahan dihapus.');
    }

    public function assignLecturer(OfferingLecturerRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $data = $request->validated();
        $this->offerings->assignLecturer($course_offering, $data['lecturer_id'], $data['teaching_role'], $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Dosen pengampu ditambahkan.');
    }

    public function updateLecturerRole(
        OfferingLecturerRequest $request,
        CourseOffering $course_offering,
        OfferingLecturer $offering_lecturer,
    ): RedirectResponse {
        $this->offerings->updateLecturerRole(
            $course_offering,
            $offering_lecturer,
            $request->validated('teaching_role'),
            $request->user(),
        );

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Peran dosen diperbarui.');
    }

    public function removeLecturer(Request $request, CourseOffering $course_offering, OfferingLecturer $offering_lecturer): RedirectResponse
    {
        $this->offerings->removeLecturer($course_offering, $offering_lecturer, $request->user());

        return redirect()->route('admin.course-offerings.show', $course_offering)->with('status', 'Dosen pengampu dihapus.');
    }
}
