<?php

namespace App\Services\Reports;

use App\Models\GradeScaleEntry;

/**
 * Definisi angka yang dipakai bersama oleh laporan akademik, dasbor, dan rekap per kelas.
 * Mengubah definisi di sini mengubah semua laporan sekaligus.
 */
final class MetricDefinitions
{
    /** Status kelas yang ikut dilaporkan. */
    public const REPORTED_OFFERING_STATUSES = ['active', 'completed'];

    /** Peserta kelas: enrollment yang masih berjalan atau selesai (dropped tidak dihitung). */
    public const PARTICIPANT_STATUSES = ['active', 'completed'];

    /** Pertemuan yang menjadi penyebut kehadiran (AttendanceReportService: pertemuan selesai). */
    public const COUNTED_SESSION_STATUS = 'completed';

    /** Status presensi yang dihitung hadir (AttendanceReportService: hadir + terlambat). */
    public const ATTENDED_STATUSES = ['present', 'late'];

    /** Tugas yang ikut direkap (AssignmentReportService: published dan closed). */
    public const REPORTED_ASSIGNMENT_STATUSES = ['published', 'closed'];

    /** Pengumpulan tugas yang dihitung "dikumpulkan". */
    public const SUBMITTED_SUBMISSION_STATUSES = ['submitted', 'graded'];

    /** Pengumpulan tugas yang menunggu dinilai (DashboardService: Perlu Dinilai). */
    public const PENDING_SUBMISSION_STATUS = 'submitted';

    /** Percobaan kuis yang jawaban esainya menunggu dinilai (DashboardService: Perlu Dinilai). */
    public const PENDING_ATTEMPT_STATUS = 'submitted';

    /** Peran pengajar yang menilai (DashboardService: Perlu Dinilai). Asisten tidak menilai. */
    public const GRADING_TEACHING_ROLES = ['coordinator', 'lecturer'];

    /** Nilai akhir yang ikut laporan: hanya yang sudah diterbitkan. */
    public const PUBLISHED_FINAL_GRADE_STATUS = 'published';

    /**
     * Persentase satu desimal; null bila penyebut nol (belum ada data).
     */
    public static function percentage(int|float $part, int|float $whole): ?float
    {
        if ($whole <= 0) {
            return null;
        }

        return round($part / $whole * 100, 1);
    }

    /** @return array<int, string> */
    public static function letters(): array
    {
        return GradeScaleEntry::LETTERS;
    }
}
