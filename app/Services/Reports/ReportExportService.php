<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Ekspor CSV laporan akademik: BOM UTF-8, pemisah ';', sel dinetralkan dari injeksi rumus. */
class ReportExportService
{
    public const TYPES = ['summary', 'offerings', 'at-risk-students', 'lecturer-workload'];

    public function __construct(
        private readonly AcademicReportService $reports,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{filename: string, content: string}
     */
    public function export(string $type, ReportFilter $filter, User $actor): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['report' => 'Jenis laporan tidak dikenal.']);
        }

        [$header, $rows] = match ($type) {
            'summary' => $this->summaryTable($filter),
            'offerings' => $this->offeringsTable($filter),
            'at-risk-students' => $this->atRiskTable($filter),
            'lecturer-workload' => $this->workloadTable($filter),
        };

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, array_map($this->safeCell(...), $header), ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->safeCell(...), $row), ';', '"', '');
        }

        rewind($stream);
        $content = "\xEF\xBB\xBF".(string) stream_get_contents($stream);
        fclose($stream);

        $this->audit->log(
            'report.exported',
            'academic',
            null,
            null,
            ['report' => $type, 'filters' => $filter->auditPayload(), 'row_count' => count($rows)],
            $actor->id,
        );

        return [
            'filename' => sprintf('laporan-%s-%s.csv', $type, now('Asia/Jakarta')->format('Ymd')),
            'content' => $content,
        ];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function summaryTable(ReportFilter $filter): array
    {
        $summary = $this->reports->summary($filter);
        $rows = [
            ['Semester', $summary['semester']['name'] ?? '-'],
            ['Kelas aktif', $summary['active_offerings']],
            ['Kelas dilaporkan', $summary['reported_offerings']],
            ['Mahasiswa terdaftar unik', $summary['unique_students']],
            ['Dosen pengampu', $summary['lecturers']],
            ['Rata-rata kehadiran (%)', $this->number($summary['average_attendance'])],
            ['Kelas dengan nilai akhir terbit (%)', $this->number($summary['published_offering_percentage'])],
            ['Rata-rata nilai akhir terbit', $this->number($summary['average_final_score'])],
        ];

        foreach ($summary['letter_distribution'] as $letter => $count) {
            $rows[] = ['Nilai huruf '.$letter, $count];
        }

        return [['Indikator', 'Nilai'], $rows];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function offeringsTable(ReportFilter $filter): array
    {
        $rows = $this->reports->allOfferings($filter)->map(fn (array $row): array => [
            $row['course_code'],
            $row['course_name'],
            $row['class_code'],
            $row['coordinator_name'] ?? '-',
            $row['participants'],
            $this->number($row['average_attendance']),
            $this->number($row['assignments_graded_percentage']),
            $row['pending_assessments'],
            $row['final_grade_status'] === 'published' ? 'Terbit' : 'Belum terbit',
            $row['final_grade_published_at'] === null ? '-' : Str::before($row['final_grade_published_at'], 'T'),
            $this->number($row['average_final_score']),
            $row['is_problematic'] ? 'Ya' : 'Tidak',
        ])->all();

        return [[
            'Kode', 'Mata kuliah', 'Kelas', 'Dosen koordinator', 'Peserta', 'Rata-rata kehadiran (%)',
            'Tugas dinilai (%)', 'Penilaian tertunda', 'Status nilai akhir', 'Tanggal terbit',
            'Rata-rata nilai akhir', 'Bermasalah',
        ], $rows];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function atRiskTable(ReportFilter $filter): array
    {
        /** @var Collection<int, array<string, mixed>> $source */
        $source = $this->reports->allAtRiskStudents($filter);
        $rows = $source->map(fn (array $row): array => [
            $row['nim'],
            $row['full_name'],
            $row['course_code'],
            $row['course_name'],
            $row['class_code'],
            $row['attended_sessions'],
            $row['total_sessions'],
            $this->number($row['attendance_percentage']),
        ])->all();

        return [['NIM', 'Nama', 'Kode', 'Mata kuliah', 'Kelas', 'Hadir', 'Pertemuan', 'Kehadiran (%)'], $rows];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function workloadTable(ReportFilter $filter): array
    {
        $rows = $this->reports->allLecturerWorkload($filter)->map(fn (array $row): array => [
            $row['nidn'],
            $row['full_name'],
            $row['offerings'],
            $row['students'],
            $row['pending_assessments'],
            $row['unpublished_offerings'],
        ])->all();

        return [['NIDN', 'Dosen', 'Kelas', 'Mahasiswa', 'Penilaian tertunda', 'Kelas nilai belum terbit'], $rows];
    }

    private function number(?float $value): string
    {
        return $value === null ? '-' : number_format($value, 1, ',', '');
    }

    private function safeCell(mixed $value): string
    {
        $value = (string) $value;
        $first = $value[0] ?? '';

        $risky = in_array($first, ['=', '@', "\t", "\r"], true)
            || (in_array($first, ['+', '-'], true) && ! preg_match('/^[+-]\d/', $value));

        return $risky ? "'".$value : $value;
    }
}
