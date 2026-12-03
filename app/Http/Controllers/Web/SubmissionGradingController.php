<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\BulkGradeSubmissionRequest;
use App\Http\Requests\Learning\GradeSubmissionRequest;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Services\Learning\SubmissionGradingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubmissionGradingController extends Controller
{
    public function __construct(private readonly SubmissionGradingService $grading) {}

    public function index(CourseOffering $course_offering, Assignment $assignment, Request $request): View
    {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:not_submitted,pending,late,graded'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $rows = $this->grading->listSubmissions($assignment, $filters, $request->user());
        $assignment->loadMissing(['section.courseOffering.course', 'section.courseOffering.semester']);
        $isAdminContext = $request->routeIs('admin.course-offerings.submissions.*');

        return view('assignments.grading.index', [
            'title' => 'Penilaian Tugas',
            'courseOffering' => $course_offering,
            'assignment' => $assignment,
            'rows' => $rows,
            'filters' => $filters,
            'canGrade' => $request->user()->can('manageGrading', $course_offering),
            'routePrefix' => $isAdminContext ? 'admin.course-offerings.submissions' : 'my-classes.submissions',
            'classRoute' => $isAdminContext ? 'admin.course-offerings.show' : 'my-classes.show',
            'reportRoute' => $isAdminContext ? 'admin.course-offerings.assignment-report.show' : 'my-classes.assignment-report.show',
        ]);
    }

    public function show(
        CourseOffering $course_offering,
        Assignment $assignment,
        AssignmentSubmission $assignment_submission,
        Request $request,
    ): View {
        abort_unless(
            $assignment->section?->course_offering_id === $course_offering->id
                && $assignment_submission->assignment_id === $assignment->id,
            404,
        );
        $submission = $this->grading->findForViewer($assignment_submission, $request->user());

        $isAdminContext = $request->routeIs('admin.course-offerings.submissions.*');

        return view('assignments.grading.show', [
            'title' => 'Detail Pengumpulan',
            'courseOffering' => $course_offering,
            'assignment' => $assignment->loadMissing('section'),
            'submission' => $submission,
            'canGrade' => $request->user()->can('manageGrading', $course_offering),
            'routePrefix' => $isAdminContext ? 'admin.course-offerings.submissions' : 'my-classes.submissions',
            'classRoute' => $isAdminContext ? 'admin.course-offerings.show' : 'my-classes.show',
        ]);
    }

    public function grade(
        GradeSubmissionRequest $request,
        CourseOffering $course_offering,
        Assignment $assignment,
        AssignmentSubmission $assignment_submission,
    ): RedirectResponse {
        abort_unless(
            $assignment->section?->course_offering_id === $course_offering->id
                && $assignment_submission->assignment_id === $assignment->id,
            404,
        );
        $data = $request->validated();
        $this->grading->grade(
            $assignment_submission,
            $data['score'] ?? null,
            $data['feedback'] ?? null,
            $request->user(),
        );

        return back()->with('status', 'Penilaian berhasil disimpan.');
    }

    public function gradeMany(
        BulkGradeSubmissionRequest $request,
        CourseOffering $course_offering,
        Assignment $assignment,
    ): RedirectResponse {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $submissions = $this->grading->gradeMany($assignment, $request->validated('entries'), $request->user());

        return back()->with('status', count($submissions).' pengumpulan berhasil dinilai.');
    }
}
