<?php

namespace App\Services\Reports;

use App\Models\Semester;

/** Filter laporan yang sudah dinormalisasi dan dibatasi cakupannya. */
final class ReportFilter
{
    public readonly ?string $semesterId;

    /**
     * @param  array<int, string>|null  $programIds  null = semua prodi (Super Admin tanpa filter prodi)
     */
    public function __construct(
        public readonly ?Semester $semester,
        public readonly ?array $programIds,
        public readonly ?string $studyProgramId = null,
        public readonly string $search = '',
        public readonly int $page = 1,
    ) {
        $this->semesterId = $semester?->id;
    }

    /**
     * Ringkasan filter untuk audit log: hanya parameter, tidak ada isi laporan.
     *
     * @return array{semester_id: ?string, study_program_id: ?string, q: ?string}
     */
    public function auditPayload(): array
    {
        return [
            'semester_id' => $this->semesterId,
            'study_program_id' => $this->studyProgramId,
            'q' => $this->search === '' ? null : $this->search,
        ];
    }
}
