<?php

use App\Models\Semester;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/ReportTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('mengisolasi data prodi lain dari kaprodi dan admin prodi', function () {
    $si = rptProgram('SI');
    $ti = rptProgram('TI');
    $semester = rptSemester(['is_active' => true]);

    $own = rptOffering($semester, $si, ['code' => 'OWN101']);
    $foreign = rptOffering($semester, $ti, ['code' => 'FOR101']);
    $ownStudent = rptStudent('231000000201', $si, 'Mahasiswa Sendiri');
    $foreignStudent = rptStudent('231000000202', $ti, 'Mahasiswa Asing');
    rptEnroll($own, $ownStudent);
    rptEnroll($foreign, $foreignStudent);
    rptTeach($own, rptLecturer('Dosen Sendiri', $si));
    rptTeach($foreign, rptLecturer('Dosen Asing', $ti));
    foreach ([$own, $foreign] as $offering) {
        foreach ([1, 2, 3, 4] as $number) {
            rptSession($offering, $number, 'completed');
        }
    }
    rptFinalGrade($foreign, $foreignStudent, 99, 'A');

    foreach (['kaprodi', 'admin_prodi'] as $role) {
        $actor = rptUser($role, $si);

        $summary = rptApi($actor, '/api/v1/reports/summary')->json('data');
        expect($summary['active_offerings'])->toBe(1)
            ->and($summary['unique_students'])->toBe(1)
            ->and($summary['lecturers'])->toBe(1)
            ->and($summary['average_final_score'])->toBeNull();

        expect(collect(rptApi($actor, '/api/v1/reports/offerings')->json('data'))->pluck('course_code')->all())->toBe(['OWN101']);
        expect(collect(rptApi($actor, '/api/v1/reports/at-risk-students')->json('data'))->pluck('nim')->all())->toBe(['231000000201']);
        expect(collect(rptApi($actor, '/api/v1/reports/lecturer-workload')->json('data'))->pluck('full_name')->all())->toBe(['Dosen Sendiri']);

        rptWeb($actor, '/laporan/kelas')->assertOk()->assertSee('OWN101')->assertDontSee('FOR101');
        rptWeb($actor, '/laporan/mahasiswa-berisiko')->assertOk()->assertDontSee('Mahasiswa Asing');
    }

    $both = rptUser('super_admin');
    expect(rptApi($both, '/api/v1/reports/offerings')->json('meta.total'))->toBe(2);
    expect(collect(rptApi($both, rptWithQuery('/api/v1/reports/offerings', ['study_program_id' => $ti->id]))->json('data'))->pluck('course_code')->all())->toBe(['FOR101']);
});

it('memakai gabungan prodi bagi pimpinan dengan lebih dari satu prodi dalam cakupan', function () {
    $si = rptProgram('SI');
    $ti = rptProgram('TI');
    $mi = rptProgram('MI');
    $semester = rptSemester(['is_active' => true]);
    rptOffering($semester, $si, ['code' => 'MUL101']);
    rptOffering($semester, $ti, ['code' => 'MUL102']);
    rptOffering($semester, $mi, ['code' => 'MUL103']);
    $actor = rptUser('kaprodi', $si);
    DB::table('user_study_programs')->insert([
        'id' => (string) Str::uuid(), 'user_id' => $actor->id, 'study_program_id' => $ti->id, 'created_at' => now(),
    ]);

    expect(rptApi($actor, '/api/v1/reports/offerings')->json('meta.total'))->toBe(2);
    expect(rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['study_program_id' => $ti->id]))->json('meta.total'))->toBe(1);
    rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['study_program_id' => $mi->id]))->assertForbidden();
});

it('memakai semester aktif sebagai default, lalu semester terbaru bila tidak ada yang aktif', function () {
    $si = rptProgram('SI');
    $old = rptSemester(['is_active' => false, 'start_date' => '2024-01-01', 'end_date' => '2024-06-30']);
    $newest = rptSemester(['is_active' => false, 'start_date' => '2027-01-01', 'end_date' => '2027-06-30']);
    rptOffering($old, $si, ['code' => 'OLD101']);
    rptOffering($newest, $si, ['code' => 'NEW101']);
    $actor = rptUser('super_admin');

    // Tanpa semester aktif => semester dengan start_date terbaru.
    $response = rptApi($actor, '/api/v1/reports/offerings')->assertOk();
    expect(collect($response->json('data'))->pluck('course_code')->all())->toBe(['NEW101'])
        ->and($response->json('meta.semester_id'))->toBe($newest->id);

    // Semester aktif mengalahkan yang terbaru.
    Semester::query()->whereKey($old->id)->update(['is_active' => true]);
    expect(collect(rptApi($actor, '/api/v1/reports/offerings')->json('data'))->pluck('course_code')->all())->toBe(['OLD101']);

    // Filter eksplisit mengalahkan default.
    expect(collect(rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['semester_id' => $newest->id]))->json('data'))->pluck('course_code')->all())->toBe(['NEW101']);
});

it('mencari kelas lewat kode atau nama mata kuliah tanpa peka huruf besar', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    rptOffering($semester, $si, ['code' => 'ALG101', 'name' => 'Algoritma Lanjut']);
    rptOffering($semester, $si, ['code' => 'BDT201', 'name' => 'Basis Data']);
    $actor = rptUser('super_admin');

    expect(collect(rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['q' => 'algo']))->json('data'))->pluck('course_code')->all())->toBe(['ALG101']);
    expect(collect(rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['q' => 'bdt']))->json('data'))->pluck('course_code')->all())->toBe(['BDT201']);
    expect(rptApi($actor, rptWithQuery('/api/v1/reports/offerings', ['q' => 'tidak-ada']))->json('meta.total'))->toBe(0);
});

it('memaginasi 20 per halaman dan menjaga jumlah query tetap tidak bergantung pada jumlah kelas', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    $lecturer = rptLecturer('Dosen Banyak', $si);
    $actor = rptUser('super_admin');

    $build = function (int $count) use ($si, $semester, $lecturer) {
        foreach (range(1, $count) as $i) {
            $offering = rptOffering($semester, $si);
            rptTeach($offering, $lecturer);
            $student = rptStudent('2310009'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT).$i, $si);
            rptEnroll($offering, $student);
            foreach ([1, 2, 3, 4] as $number) {
                rptSession($offering, $number, 'completed');
            }
        }
    };

    $paths = [...rptApiPaths(), ...rptWebPaths()];
    $measure = function () use ($actor, $paths): array {
        $counts = [];
        foreach ($paths as $path) {
            $counts[$path] = rptQueryCount(fn () => str_starts_with($path, '/api')
                ? rptApi($actor, $path)->assertOk()
                : rptWeb($actor, $path)->assertOk());
        }

        return $counts;
    };

    $build(3);
    $measure(); // pemanasan: cache izin Spatie dimuat sekali
    $small = $measure();
    $build(30);
    $large = $measure();

    foreach ($paths as $path) {
        expect($large[$path])->toBe($small[$path])->and($large[$path])->toBeLessThanOrEqual(30);
    }

    $first = rptApi($actor, '/api/v1/reports/offerings')->json();
    expect($first['data'])->toHaveCount(20)
        ->and($first['meta']['total'])->toBe(33)
        ->and($first['meta']['per_page'])->toBe(20)
        ->and($first['meta']['last_page'])->toBe(2);
    expect(rptApi($actor, '/api/v1/reports/offerings?page=2')->json('data'))->toHaveCount(13);
});
