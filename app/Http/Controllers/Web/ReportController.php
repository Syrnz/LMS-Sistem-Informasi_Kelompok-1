<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Services\Reports\AcademicReportService;
use App\Services\Reports\ReportExportService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Halaman laporan akademik lintas kelas (hanya baca). Otorisasi ada di ReportFilterRequest.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly AcademicReportService $reports,
        private readonly ReportExportService $exports,
    ) {}

    public function summary(ReportFilterRequest $request): View
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());

        return $this->page($request, 'reports.summary', 'Laporan Akademik', 'summary', $filter, [
            'summary' => $this->reports->summary($filter),
        ]);
    }

    public function offerings(ReportFilterRequest $request): View
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());

        return $this->page($request, 'reports.offerings', 'Rekap per Kelas', 'offerings', $filter, [
            'rows' => $this->reports->offerings($filter)->withQueryString(),
        ]);
    }

    public function atRiskStudents(ReportFilterRequest $request): View
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());

        return $this->page($request, 'reports.at-risk-students', 'Mahasiswa Berisiko Kehadiran', 'at-risk-students', $filter, [
            'rows' => $this->reports->atRiskStudents($filter)->withQueryString(),
            'threshold' => (float) config('lms.reports.attendance_risk_threshold', 75),
            'minimumSessions' => (int) config('lms.reports.min_sessions_for_risk', 4),
        ]);
    }

    public function lecturerWorkload(ReportFilterRequest $request): View
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());

        return $this->page($request, 'reports.lecturer-workload', 'Beban Dosen', 'lecturer-workload', $filter, [
            'rows' => $this->reports->lecturerWorkload($filter)->withQueryString(),
        ]);
    }

    public function export(ReportFilterRequest $request, string $report): StreamedResponse
    {
        abort_unless(in_array($report, ReportExportService::TYPES, true), 404);

        $filter = $this->reports->resolveFilter($request->user(), $request->validated());
        $csv = $this->exports->export($report, $filter, $request->user());

        return response()->streamDownload(
            static fn () => print $csv['content'],
            $csv['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /** @param array<string, mixed> $data */
    private function page(ReportFilterRequest $request, string $view, string $title, string $tab, mixed $filter, array $data): View
    {
        return view($view, $data + [
            'title' => $title,
            'tab' => $tab,
            'filter' => $filter,
            'options' => $this->reports->filterOptions($request->user()),
            'query' => $request->safe()->only(['semester_id', 'study_program_id', 'q']),
        ]);
    }
}
