<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\FinalGradePublishRequest;
use App\Http\Requests\Learning\FinalGradeUnpublishRequest;
use App\Models\CourseOffering;
use App\Services\Learning\FinalGradeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinalGradeController extends Controller
{
    public function __construct(private readonly FinalGradeService $finalGrades) {}

    public function index(Request $request): View
    {
        return view('final-grades.index', [
            'title' => 'Nilai',
            'grades' => $this->finalGrades->listForStudent($request->user()),
        ]);
    }

    public function publish(FinalGradePublishRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $result = $this->finalGrades->publish(
            $course_offering,
            (bool) ($request->validated()['confirm_incomplete'] ?? false),
            $request->user(),
        );

        return back()->with('status', "Nilai akhir berhasil dipublikasikan untuk {$result['student_count']} mahasiswa.");
    }

    public function unpublish(FinalGradeUnpublishRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $result = $this->finalGrades->unpublish(
            $course_offering,
            (string) $request->validated()['reason'],
            $request->user(),
        );

        return back()->with('status', "Publikasi nilai akhir dicabut untuk {$result['student_count']} mahasiswa.");
    }

    public function download(Request $request, CourseOffering $course_offering): StreamedResponse
    {
        $course_offering->loadMissing('course');
        $csv = $this->finalGrades->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
