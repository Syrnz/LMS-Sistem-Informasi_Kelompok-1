<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Http\Resources\ReportAtRiskStudentResource;
use App\Http\Resources\ReportLecturerWorkloadResource;
use App\Http\Resources\ReportOfferingResource;
use App\Http\Resources\ReportSummaryResource;
use App\Services\Reports\AcademicReportService;
use App\Services\Reports\ReportExportService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan akademik lintas kelas (hanya baca). Otorisasi ada di ReportFilterRequest
 * (ability viewAcademicReports), bukan middleware role.
 */
class ReportController extends ApiController
{
    public function __construct(
        private readonly AcademicReportService $reports,
        private readonly ReportExportService $exports,
    ) {}

    public function summary(ReportFilterRequest $request): JsonResponse
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());

        return $this->data(
            ReportSummaryResource::make($this->reports->summary($filter))->resolve(),
            meta: ['semester_id' => $filter->semesterId],
        );
    }

    public function offerings(ReportFilterRequest $request): JsonResponse
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());
        $rows = $this->reports->offerings($filter);

        return $this->data(ReportOfferingResource::collection($rows->getCollection())->resolve(), meta: $this->pageMeta($rows, $filter->semesterId));
    }

    public function atRiskStudents(ReportFilterRequest $request): JsonResponse
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());
        $rows = $this->reports->atRiskStudents($filter);

        return $this->data(ReportAtRiskStudentResource::collection($rows->getCollection())->resolve(), meta: $this->pageMeta($rows, $filter->semesterId));
    }

    public function lecturerWorkload(ReportFilterRequest $request): JsonResponse
    {
        $filter = $this->reports->resolveFilter($request->user(), $request->validated());
        $rows = $this->reports->lecturerWorkload($filter);

        return $this->data(ReportLecturerWorkloadResource::collection($rows->getCollection())->resolve(), meta: $this->pageMeta($rows, $filter->semesterId));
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

    /** @return array<string, int|string|null> */
    private function pageMeta(LengthAwarePaginator $rows, ?string $semesterId): array
    {
        return [
            'current_page' => $rows->currentPage(),
            'per_page' => $rows->perPage(),
            'total' => $rows->total(),
            'last_page' => $rows->lastPage(),
            'semester_id' => $semesterId,
        ];
    }
}
