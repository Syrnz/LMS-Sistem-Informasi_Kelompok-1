<?php

use App\Models\Lecturer;
use App\Services\DashboardService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/ReportTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('menghitung ringkasan semester dari data yang dihitung manual', function () {
    rptAccuracyData();

    $summary = rptApi(rptUser('super_admin'), '/api/v1/reports/summary')->assertOk()->json('data');

    // Kelas dilaporkan: o1 (active), o2 (active), o3 (completed). Kelas draf/batal tidak dihitung.
    expect($summary['active_offerings'])->toBe(2)
        ->and($summary['reported_offerings'])->toBe(3)
        // Mahasiswa unik berstatus active/completed: a,b,c (o1), a (o2), e (o3) => a,b,c,e = 4. d dropped tidak dihitung.
        ->and($summary['unique_students'])->toBe(4)
        // Dosen unik pada semua peran: l1, l2, l3 = 3.
        ->and($summary['lecturers'])->toBe(3)
        // o1: 4 pertemuan selesai x 3 peserta = 12 slot; hadir/terlambat: a=3, b=1, c=0 => 4. 4/12 = 33,3%. (d dropped, sesi scheduled/cancelled tidak dihitung.)
        ->and($summary['average_attendance'])->toBe(33.3)
        // Kelas berstatus terbit: o1 dan o3 dari 3 kelas => 66,7%.
        ->and($summary['published_offering_percentage'])->toBe(66.7)
        // Nilai terbit: 90, 70 (o1), 100 (o3). Draf 20 diabaikan. (90+70+100)/3 = 86,67.
        ->and($summary['average_final_score'])->toBe(86.7)
        ->and($summary['letter_distribution'])->toBe(['A' => 2, 'AB' => 0, 'B' => 1, 'BC' => 0, 'C' => 0, 'D' => 0, 'E' => 0]);
});

it('menghitung rekap per kelas: kehadiran, tugas dinilai, penilaian tertunda, nilai akhir', function () {
    $data = rptAccuracyData();

    $rows = collect(rptApi(rptUser('super_admin'), '/api/v1/reports/offerings')->assertOk()->json('data'))->keyBy('course_code');

    // o1: peserta active/completed = a,b,c = 3.
    $o1 = $rows['RPT101'];
    expect($o1['participants'])->toBe(3)
        ->and($o1['coordinator_name'])->toBe('Dosen Koordinator')
        ->and($o1['average_attendance'])->toBe(33.3)
        // Tugas berstatus submitted/graded: T1 (a graded, b,c,d submitted) + T2 (a,b,d graded) = 7; dinilai 4 => 57,1%.
        ->and($o1['assignments_submitted'])->toBe(7)
        ->and($o1['assignments_graded'])->toBe(4)
        ->and($o1['assignments_graded_percentage'])->toBe(57.1)
        // Tertunda: tugas submitted belum dinilai = 3 (b,c,d pada T1); esai attempt submitted & graded_at null = 2 (a,d). Total 5.
        ->and($o1['pending_assessments'])->toBe(5)
        ->and($o1['final_grade_status'])->toBe('published')
        ->and($o1['final_grade_published_at'])->not->toBeNull()
        // Nilai akhir terbit o1: (90+70)/2 = 80. Draf c=20 tidak dihitung.
        ->and($o1['average_final_score'])->toEqual(80);

    $o2 = $rows['RPT102'];
    expect($o2['participants'])->toBe(1)
        ->and($o2['average_attendance'])->toBeNull()
        ->and($o2['assignments_graded_percentage'])->toBeNull()
        ->and($o2['pending_assessments'])->toBe(0)
        ->and($o2['final_grade_status'])->toBe('not_published')
        ->and($o2['final_grade_published_at'])->toBeNull()
        ->and($o2['average_final_score'])->toBeNull();

    $o3 = $rows['RPT103'];
    expect($o3['participants'])->toBe(1)
        ->and($o3['final_grade_status'])->toBe('published')
        ->and($o3['average_final_score'])->toEqual(100);

    expect($rows)->toHaveCount(3);
});

it('menghitung beban dosen per dosen', function () {
    $data = rptAccuracyData();

    $rows = collect(rptApi(rptUser('super_admin'), '/api/v1/reports/lecturer-workload')->assertOk()->json('data'))
        ->keyBy('full_name');

    // l1 (koordinator o1 dan o3): kelas 2; mahasiswa 3 (o1) + 1 (o3) = 4; tertunda o1 = 5 + o3 = 0 => 5; nilai belum terbit 0.
    expect($rows['Dosen Koordinator'])->toMatchArray([
        'offerings' => 2, 'students' => 4, 'pending_assessments' => 5, 'unpublished_offerings' => 0,
    ]);
    // l2 (pengampu o1, koordinator o2): kelas 2; mahasiswa 3 + 1 = 4; tertunda 5 + 0; belum terbit: o2 = 1.
    expect($rows['Dosen Pengampu'])->toMatchArray([
        'offerings' => 2, 'students' => 4, 'pending_assessments' => 5, 'unpublished_offerings' => 1,
    ]);
    // l3 (asisten o2): kelas 1; mahasiswa 1; asisten tidak menilai => tertunda 0; belum terbit 1.
    expect($rows['Dosen Asisten'])->toMatchArray([
        'offerings' => 1, 'students' => 1, 'pending_assessments' => 0, 'unpublished_offerings' => 1,
    ]);
});

it('selaras dengan angka "Perlu Dinilai" pada dasbor dosen', function () {
    $data = rptAccuracyData();
    $lecturer = Lecturer::query()->findOrFail($data['l2']->id);
    $lecturer->user->assignRole('dosen');

    $dashboard = collect(app(DashboardService::class)->cards($lecturer->user)['cards'])
        ->firstWhere('label', 'Perlu Dinilai');
    $workload = collect(rptApi(rptUser('super_admin'), '/api/v1/reports/lecturer-workload')->json('data'))
        ->firstWhere('full_name', 'Dosen Pengampu');

    expect($workload['pending_assessments'])->toBe($dashboard['value']);
});

it('hanya menghitung nilai akhir berstatus terbit pada rata-rata dan distribusi', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    $offering = rptOffering($semester, $si);
    $student = rptStudent('231000000010', $si);
    $other = rptStudent('231000000011', $si);
    rptEnroll($offering, $student);
    rptEnroll($offering, $other);
    rptFinalGrade($offering, $student, 50, 'C', 'draft');
    rptFinalGrade($offering, $other, 10, 'E', 'draft');

    $actor = rptUser('super_admin');
    $summary = rptApi($actor, '/api/v1/reports/summary')->json('data');
    $row = rptApi($actor, '/api/v1/reports/offerings')->json('data.0');

    expect($summary['average_final_score'])->toBeNull()
        ->and(array_sum($summary['letter_distribution']))->toBe(0)
        ->and($summary['published_offering_percentage'])->toEqual(0)
        ->and($row['average_final_score'])->toBeNull()
        ->and($row['final_grade_status'])->toBe('not_published');
});

it('menandai kelas bermasalah: nilai belum terbit setelah semester berakhir atau penilaian tertunda melewati ambang', function () {
    config(['lms.reports.pending_threshold' => 2]);
    $si = rptProgram('SI');
    $ended = rptSemester(['is_active' => true, 'start_date' => '2020-01-01', 'end_date' => '2020-06-30']);
    $endedOffering = rptOffering($ended, $si, ['code' => 'END101']);
    $endedStudent = rptStudent('231000000020', $si);
    rptEnroll($endedOffering, $endedStudent);
    $actor = rptUser('super_admin');

    $row = rptApi($actor, '/api/v1/reports/offerings')->json('data.0');
    expect($row['course_code'])->toBe('END101')
        ->and($row['is_problematic'])->toBeTrue()
        ->and($row['problem_reasons'])->toContain('semester_ended_unpublished');

    rptFinalGrade($endedOffering, $endedStudent, 80, 'A');
    $row = rptApi($actor, '/api/v1/reports/offerings')->json('data.0');
    expect($row['is_problematic'])->toBeFalse();

    $running = rptSemester(['is_active' => false, 'start_date' => '2026-01-01', 'end_date' => '2099-12-31']);
    $runningOffering = rptOffering($running, $si, ['code' => 'RUN101']);
    $section = rptSection($runningOffering);
    $assignment = rptAssignment($section);
    foreach (['231000000021', '231000000022', '231000000023'] as $nim) {
        $pending = rptStudent($nim, $si);
        rptEnroll($runningOffering, $pending);
        rptSubmission($assignment, $pending, 'submitted');
    }

    $row = rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['semester_id' => $running->id]))->json('data.0');
    expect($row['pending_assessments'])->toBe(3)
        ->and($row['is_problematic'])->toBeTrue()
        ->and($row['problem_reasons'])->toBe(['pending_over_threshold']);
});
