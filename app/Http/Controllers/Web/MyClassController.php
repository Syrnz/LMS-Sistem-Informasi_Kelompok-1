<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Services\Academic\ClassSessionService;
use App\Services\Academic\MyClassService;
use App\Services\Learning\CourseSectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyClassController extends Controller
{
    public function __construct(private readonly MyClassService $classes) {}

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
            'attendanceSummary' => $user->hasRole('mahasiswa')
                ? $classSessions->attendanceSummary($course_offering, $user)
                : null,
            'sessionRoutePrefix' => 'my-classes.sessions',
            'sessionScheduleDays' => $item->schedules->pluck('day_of_week')->unique()->values(),
            'nextMeetingNumber' => ((int) $sessions->max('meeting_number')) + 1,
        ]);
    }
}
