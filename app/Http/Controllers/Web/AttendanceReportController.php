<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportController extends Controller
{
    public function __construct(private readonly AttendanceReportService $reports) {}

    public function show(Request $request, CourseOffering $course_offering): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        if (filled($filters['q'] ?? null) && mb_strlen(trim($filters['q'])) < 2) {
            throw ValidationException::withMessages([
                'q' => 'Masukkan minimal 2 karakter untuk mencari peserta.',
            ]);
        }

        $course_offering->loadMissing(['course.studyProgram', 'semester.academicYear']);

        return view('admin.course-offerings.attendance-report', [
            'title' => 'Rekap Presensi',
            'item' => $course_offering,
            'report' => $this->reports->forOffering($course_offering, $filters, $request->user()),
            'filters' => $filters,
            'isMyClassReport' => $request->routeIs('my-classes.attendance-report.*'),
        ]);
    }

    public function download(Request $request, CourseOffering $course_offering): StreamedResponse
    {
        $csv = $this->reports->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
