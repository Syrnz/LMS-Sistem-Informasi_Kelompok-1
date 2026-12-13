<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Services\Learning\FinalGradeService;
use App\Services\Learning\GradebookService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GradebookController extends Controller
{
    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly FinalGradeService $finalGrades,
    ) {}

    public function show(Request $request, CourseOffering $course_offering): View
    {
        $book = $this->gradebook->forOffering($course_offering, $request->user());
        $course_offering->loadMissing(['course', 'semester.academicYear']);

        return view('assessment.gradebook', [
            'title' => 'Buku Nilai',
            'item' => $course_offering,
            'items' => $book['items'],
            'rows' => $book['rows'],
            'summary' => $book['summary'],
            'canManage' => Gate::forUser($request->user())->allows('manageGrading', $course_offering),
            'finalGrades' => $this->finalGrades->overview($course_offering, $request->user()),
            'canPublish' => Gate::forUser($request->user())->allows('publishGrades', $course_offering),
        ]);
    }

    public function download(Request $request, CourseOffering $course_offering): StreamedResponse
    {
        $course_offering->loadMissing('course');
        $csv = $this->gradebook->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
