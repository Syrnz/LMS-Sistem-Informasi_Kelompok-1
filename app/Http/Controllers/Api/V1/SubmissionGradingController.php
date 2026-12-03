<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\BulkGradeSubmissionRequest;
use App\Http\Requests\Learning\GradeSubmissionRequest;
use App\Http\Resources\AssignmentReportRowResource;
use App\Http\Resources\AssignmentSubmissionResource;
use App\Http\Resources\SubmissionRosterResource;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Services\Learning\AssignmentReportService;
use App\Services\Learning\SubmissionGradingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionGradingController extends ApiController
{
    public function __construct(
        private readonly SubmissionGradingService $grading,
        private readonly AssignmentReportService $reports,
    ) {}

    public function index(Assignment $assignment, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:not_submitted,pending,late,graded'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $rows = $this->grading->listSubmissions($assignment, $filters, $request->user());

        return $this->data(SubmissionRosterResource::collection($rows)->resolve($request), meta: [
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
        ]);
    }

    public function show(AssignmentSubmission $assignment_submission, Request $request): JsonResponse
    {
        $submission = $this->grading->findForViewer($assignment_submission, $request->user());

        return $this->data((new AssignmentSubmissionResource($submission))->resolve($request));
    }

    public function grade(
        GradeSubmissionRequest $request,
        AssignmentSubmission $assignment_submission,
    ): JsonResponse {
        $data = $request->validated();
        $submission = $this->grading->grade(
            $assignment_submission,
            $data['score'] ?? null,
            $data['feedback'] ?? null,
            $request->user(),
        );

        return $this->data((new AssignmentSubmissionResource($submission))->resolve($request));
    }

    public function gradeMany(BulkGradeSubmissionRequest $request, Assignment $assignment): JsonResponse
    {
        $submissions = $this->grading->gradeMany(
            $assignment,
            $request->validated('entries'),
            $request->user(),
        );

        return $this->data(AssignmentSubmissionResource::collection($submissions)->resolve($request), meta: [
            'updated' => $submissions->count(),
        ]);
    }

    public function report(
        Request $request,
        CourseOffering $course_offering,
    ): JsonResponse {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $report = $this->reports->forOffering($course_offering, $filters, $request->user());
        $rows = $report['rows'];

        return $this->data(AssignmentReportRowResource::collection($rows)->resolve($request), meta: [
            'assignments' => $report['assignments'],
            'summary' => $report['summary'],
            'current_page' => $rows->currentPage(),
            'last_page' => $rows->lastPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
        ]);
    }

    public function exportReport(Request $request, CourseOffering $course_offering): StreamedResponse
    {
        $csv = $this->reports->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
