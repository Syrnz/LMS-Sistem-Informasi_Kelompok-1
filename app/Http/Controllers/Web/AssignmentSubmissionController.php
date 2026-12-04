<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\SubmissionRequest;
use App\Models\Assignment;
use App\Models\CourseOffering;
use App\Services\Learning\SubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AssignmentSubmissionController extends Controller
{
    public function __construct(private readonly SubmissionService $submissions) {}

    public function show(CourseOffering $course_offering, Assignment $assignment, Request $request): View
    {
        $detail = $this->submissions->detailForStudent($assignment, $request->user());
        abort_unless($detail['assignment']->section->course_offering_id === $course_offering->id, 404);
        $detail['course_offering'] = $course_offering;
        $detail['idempotencyKey'] = (string) Str::uuid();

        return view('assignments.show', $detail);
    }

    public function store(
        SubmissionRequest $request,
        CourseOffering $course_offering,
        Assignment $assignment,
    ): RedirectResponse {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $attempt = $this->submissions->submit($assignment, $request->validated(), $request->user());

        return redirect()->route('my-classes.assignments.show', [$course_offering, $assignment])
            ->with('status', $attempt->wasRecentlyCreated
                ? 'Pengumpulan tugas berhasil disimpan.'
                : 'Pengumpulan ini sudah tercatat sebelumnya.');
    }
}
