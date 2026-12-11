<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceReportService;
use App\Services\Academic\ClassSessionService;
use App\Services\Academic\MyClassService;
use App\Services\Learning\AssignmentService;
use App\Services\Learning\CourseSectionService;
use App\Services\Learning\FinalGradeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyClassController extends Controller
{
    public function __construct(
        private readonly MyClassService $classes,
        private readonly AttendanceReportService $attendanceReports,
        private readonly FinalGradeService $finalGrades,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'semester' => ['nullable', Rule::in(['active', 'all'])],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
        $filters['semester'] ??= 'active';

        return view('my-classes.index', [
            'title' => 'Kelas Saya',
            'items' => $this->classes->paginate($request->user(), $filters),
            'filters' => $filters,
        ]);
    }

    public function show(
        Request $request,
        CourseOffering $course_offering,
        CourseSectionService $sections,
        ClassSessionService $classSessions,
        AssignmentService $assignments,
    ): View {
        Gate::authorize('viewMyClass', $course_offering);
        $user = $request->user();
        $assignment = $user->lecturer
            ? $course_offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->first()
            : null;
        $isLecturer = $user->hasRole('dosen') && $assignment !== null;
        $isStudentPreview = $isLecturer && $request->query('preview') === 'student';
        $item = $this->classes->detail($course_offering, $user);
        $sessions = $classSessions->list($course_offering, $user);
        $assignmentFilters = $request->validate([
            'assignments_page' => ['nullable', 'integer', 'min:1'],
        ]);
        $isStudent = $user->hasRole('mahasiswa');
        $attendanceReport = $isStudent
            ? $this->attendanceReports->forStudent($course_offering, $user)
            : null;
        $studentFinalGrade = $isStudent
            ? $this->finalGrades->forStudentInOffering($course_offering, $user)
            : null;
        $assignmentPage = $isStudentPreview || $user->can('viewAssignments', $course_offering)
            ? $assignments->paginateForOffering(
                $course_offering,
                ['assignments_page' => $assignmentFilters['assignments_page'] ?? 1],
                $user,
                pageName: 'assignments_page',
                studentPreview: $isStudentPreview,
            )
            : null;

        return view('my-classes.show', [
            'title' => 'Detail Kelas',
            'item' => $item,
            'isLecturer' => $isLecturer,
            'isStudentPreview' => $isStudentPreview,
            'sections' => $sections->list($course_offering, $user, $isStudentPreview),
            'isContentManager' => ! $isStudentPreview && $user->can('manageContent', $course_offering),
            'isAssistant' => $assignment?->teaching_role === 'assistant',
            'sessions' => $sessions,
            'canManageSessions' => $user->can('manageSessions', $course_offering),
            'isStudent' => $isStudent,
            'studentFinalGrade' => $studentFinalGrade,
            'attendanceSummary' => $attendanceReport === null ? null : [
                'percentage' => $attendanceReport['percentage'],
                'completed_sessions' => $attendanceReport['completed_sessions'],
                'present' => $attendanceReport['counts']['present'],
                'late' => $attendanceReport['counts']['late'],
                'absent' => $attendanceReport['counts']['absent'],
                'excused' => $attendanceReport['counts']['excused'],
                'below_minimum' => $attendanceReport['below_minimum'],
                'minimum_percentage' => $attendanceReport['minimum_percentage'],
            ],
            'studentAttendanceReport' => $attendanceReport,
            'sessionRoutePrefix' => 'my-classes.sessions',
            'sessionScheduleDays' => $item->schedules->pluck('day_of_week')->unique()->values(),
            'nextMeetingNumber' => ((int) $sessions->max('meeting_number')) + 1,
            'assignments' => $assignmentPage,
            'assignmentSections' => $sections->list($course_offering, $user, $isStudentPreview),
            'assignmentRoutePrefix' => 'my-classes.assignments',
            'canManageAssignments' => ! $isStudentPreview && $user->can('manageAssignments', $course_offering),
            'canViewAssignmentReport' => ! $isStudentPreview && $user->can('viewAssignmentReport', $course_offering),
            'canViewSubmissions' => ! $isStudentPreview && $user->can('viewSubmissions', $course_offering),
            'submissionRoutePrefix' => 'my-classes.submissions',
        ]);
    }
}
