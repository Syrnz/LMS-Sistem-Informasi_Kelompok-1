<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\AttendanceReportResource;
use App\Models\CourseOffering;
use App\Services\Academic\AttendanceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseOfferingAttendanceReportController extends ApiController
{
    public function __construct(private readonly AttendanceReportService $reports) {}

    public function index(Request $request, CourseOffering $course_offering): JsonResponse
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

        $report = $this->reports->forOffering($course_offering, $filters, $request->user());
        $rows = $report['rows'];

        return $this->data(AttendanceReportResource::collection($rows)->resolve(), meta: [
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
            'last_page' => $rows->lastPage(),
            'completed_sessions' => $report['completed_sessions'],
            'minimum_percentage' => $report['minimum_percentage'],
        ]);
    }

    public function export(Request $request, CourseOffering $course_offering): StreamedResponse
    {
        $csv = $this->reports->csvForOffering($course_offering, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
