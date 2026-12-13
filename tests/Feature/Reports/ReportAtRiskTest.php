<?php

use App\Models\Semester;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/ReportTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

/** Kelas aktif dengan $total pertemuan selesai; mengembalikan [kelas, daftar sesi]. */
function rptRiskOffering(int $total, string $status = 'active', ?string $code = null): array
{
    $si = rptProgram('SI');
    $semester = Semester::query()->where('is_active', true)->first() ?? rptSemester(['is_active' => true]);
    $offering = rptOffering($semester, $si, array_filter(['status' => $status, 'code' => $code]));
    $sessions = [];
    foreach (range(1, $total) as $number) {
        $sessions[$number] = rptSession($offering, $number, 'completed');
    }

    return [$offering, $sessions];
}

it('menampilkan mahasiswa di bawah ambang dan menghormati minimal pertemuan', function () {
    config(['lms.reports.attendance_risk_threshold' => 75, 'lms.reports.min_sessions_for_risk' => 4]);
    $si = rptProgram('SI');

    [$offering, $sessions] = rptRiskOffering(4, 'active', 'RSK101');
    $low = rptStudent('231000000101', $si, 'Rendah Satu');
    $lowest = rptStudent('231000000102', $si, 'Paling Rendah');
    $edge = rptStudent('231000000103', $si, 'Tepat Ambang');
    $dropped = rptStudent('231000000104', $si, 'Mundur');
    foreach ([$low, $lowest, $edge] as $student) {
        rptEnroll($offering, $student);
    }
    rptEnroll($offering, $dropped, 'dropped');

    // low: 2 dari 4 hadir = 50%. lowest: 0 dari 4 = 0%. edge: 3 dari 4 = 75% (tidak di bawah ambang).
    rptAttend($sessions[1], $low, 'present');
    rptAttend($sessions[2], $low, 'late');
    rptAttend($sessions[1], $edge, 'present');
    rptAttend($sessions[2], $edge, 'present');
    rptAttend($sessions[3], $edge, 'late');

    // Kelas baru berjalan: hanya 3 pertemuan selesai (< minimal 4) => tidak ditandai.
    [$early] = rptRiskOffering(3, 'active', 'RSK102');
    rptEnroll($early, $low);

    // Kelas selesai (bukan aktif) => tidak ikut.
    [$finished] = rptRiskOffering(4, 'completed', 'RSK103');
    rptEnroll($finished, $low);

    $response = rptApi(rptUser('super_admin'), '/api/v1/reports/at-risk-students')->assertOk();
    $rows = $response->json('data');

    expect(collect($rows)->pluck('nim')->all())->toBe(['231000000102', '231000000101'])
        ->and($rows[0]['attendance_percentage'])->toEqual(0)
        ->and($rows[1]['attendance_percentage'])->toEqual(50)
        ->and($rows[1]['course_code'])->toBe('RSK101')
        ->and($rows[1]['attended_sessions'])->toBe(2)
        ->and($rows[1]['total_sessions'])->toBe(4);
});

it('mengikuti ambang dan minimal pertemuan dari konfigurasi', function () {
    $si = rptProgram('SI');
    [$offering, $sessions] = rptRiskOffering(2, 'active', 'CFG101');
    $student = rptStudent('231000000110', $si);
    rptEnroll($offering, $student);
    rptAttend($sessions[1], $student, 'present');

    $actor = rptUser('super_admin');
    config(['lms.reports.min_sessions_for_risk' => 4]);
    expect(rptApi($actor, '/api/v1/reports/at-risk-students')->json('data'))->toBe([]);

    config(['lms.reports.min_sessions_for_risk' => 2, 'lms.reports.attendance_risk_threshold' => 50]);
    expect(rptApi($actor, '/api/v1/reports/at-risk-students')->json('data'))->toBe([]);

    config(['lms.reports.attendance_risk_threshold' => 51]);
    expect(rptApi($actor, '/api/v1/reports/at-risk-students')->json('data'))->toHaveCount(1);
});

it('tidak memuat nilai individu pada respons mahasiswa berisiko', function () {
    $si = rptProgram('SI');
    [$offering] = rptRiskOffering(4, 'active', 'PRV101');
    $student = rptStudent('231000000120', $si);
    rptEnroll($offering, $student);
    $section = rptSection($offering);
    rptSubmission(rptAssignment($section), $student, 'graded', 77);
    rptFinalGrade($offering, $student, 77, 'B');

    $row = rptApi(rptUser('super_admin'), '/api/v1/reports/at-risk-students')->assertOk()->json('data.0');

    expect(array_keys($row))->toEqualCanonicalizing([
        'nim', 'full_name', 'course_code', 'course_name', 'class_code',
        'attended_sessions', 'total_sessions', 'attendance_percentage',
    ]);
    expect(json_encode($row))->not->toContain('score')->not->toContain('letter')->not->toContain('grade');
});

it('mengabaikan sesi terjadwal dan batal dari penyebut kehadiran', function () {
    $si = rptProgram('SI');
    [$offering, $sessions] = rptRiskOffering(4, 'active', 'DEN101');
    rptSession($offering, 5, 'scheduled');
    rptSession($offering, 6, 'cancelled');
    $student = rptStudent('231000000130', $si);
    rptEnroll($offering, $student);
    foreach ([1, 2, 3, 4] as $number) {
        rptAttend($sessions[$number], $student, 'present');
    }

    expect(rptApi(rptUser('super_admin'), '/api/v1/reports/at-risk-students')->json('data'))->toBe([]);
});
