<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require_once __DIR__.'/../Hub/HubTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('menampilkan identitas dan data akademik mahasiswa yang sedang login saja', function () {
    $si = rptProgram('SI');
    $me = hubStudent('231000000001', $si, 'Saya Sendiri');
    hubStudent('239999999999', $si, 'Orang Lain Rahasia');

    rptWeb($me, '/profil')->assertOk()
        ->assertSee('Saya Sendiri')->assertSee($me->email)
        ->assertSee('231000000001')->assertSee('Prodi SI')->assertSee('2022')
        ->assertSee('Mahasiswa')->assertSee('Telepon')->assertSee('-')
        ->assertDontSee('239999999999')->assertDontSee('Orang Lain Rahasia');
});

it('menampilkan NIDN dan jabatan akademik dosen', function () {
    $lecturer = hubLecturer('Dosen Profil', rptProgram('SI'));
    $lecturer->lecturer->update(['academic_rank' => 'Lektor Kepala']);

    rptWeb($lecturer, '/profil')->assertOk()
        ->assertSee($lecturer->lecturer->nidn)->assertSee('Lektor Kepala')
        ->assertSee('Dosen Profil')->assertSee('Dosen');
});

it('menampilkan seluruh prodi yang dikelola admin prodi dan kaprodi', function () {
    $si = rptProgram('SI');
    $ti = rptProgram('TI');
    rptProgram('MI');

    foreach (['admin_prodi', 'kaprodi'] as $role) {
        $user = rptUser($role, $si);
        DB::table('user_study_programs')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $user->id, 'study_program_id' => $ti->id, 'created_at' => now(),
        ]);

        rptWeb($user, '/profil')->assertOk()
            ->assertSee('Prodi SI')->assertSee('Prodi TI')->assertDontSee('Prodi MI');
    }
});

it('merender super admin tanpa bagian profil akademik dan tanpa formulir edit', function () {
    $response = rptWeb(rptUser('super_admin'), '/profil')->assertOk()
        ->assertSee('Super Admin')
        ->assertSee('Ganti kata sandi')
        ->assertSee('Data akademik diubah oleh Admin Prodi');

    expect($response->getContent())
        ->not->toContain('name="user_id"')
        ->not->toContain('NIDN')
        ->not->toContain('NIM');
});

it('menghitung kelas aktif sesuai definisi kelas saya', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    $student = hubStudent('231000000002', $si);
    $other = hubStudent('231000000003', $si);

    rptEnroll(rptOffering($semester, $si), $student->student);
    rptEnroll(rptOffering($semester, $si), $student->student);
    rptEnroll(rptOffering($semester, $si), $student->student, 'dropped');
    rptEnroll(rptOffering($semester, $si, ['status' => 'draft']), $student->student);
    rptEnroll(rptOffering($semester, $si), $other->student);

    expect(rptWeb($student, '/profil')->viewData('activeClassCount'))->toBe(2);

    $dosen = hubLecturer('Dosen Hitung', $si);
    rptTeach(rptOffering($semester, $si), $dosen->lecturer);
    rptTeach(rptOffering($semester, $si, ['status' => 'completed']), $dosen->lecturer);

    expect(rptWeb($dosen, '/profil')->viewData('activeClassCount'))->toBe(1);
});

it('tidak menerima id pengguna lain lewat query string', function () {
    $si = rptProgram('SI');
    $me = hubStudent('231000000004', $si, 'Saya');
    $other = hubStudent('231000000005', $si, 'Pengguna Lain');

    rptWeb($me, '/profil?user_id='.$other->id.'&id='.$other->id)->assertOk()
        ->assertSee('231000000004')->assertDontSee('231000000005')->assertDontSee('Pengguna Lain');
});

it('mengalihkan tamu, memindahkan /profile permanen, dan menautkan dropdown ke profil', function () {
    Auth::forgetGuards();
    $this->get('/profil')->assertRedirect(route('login'));
    Auth::forgetGuards();
    $this->get('/profile')->assertRedirect(route('login'));

    $user = rptUser('super_admin');
    rptWeb($user, '/profile')->assertStatus(301)->assertRedirect('/profil');

    rptWeb($user, '/dashboard')->assertOk()
        ->assertSee('href="'.route('profile.show').'"', false)
        ->assertDontSee('href="/profile"', false);
});

it('konsisten dengan endpoint /api/v1/me tanpa membocorkan kredensial', function () {
    $si = rptProgram('SI');
    $student = hubStudent('231000000006', $si, 'Selaras');

    $profile = rptApi($student, '/api/v1/me')->assertOk()->json('data.profile');
    $page = rptWeb($student, '/profil')->assertOk();

    foreach (['nim', 'full_name', 'entry_year'] as $key) {
        $page->assertSee((string) $profile[$key]);
    }
    $page->assertSee($profile['study_program']['name']);

    expect(array_keys($profile))->not->toContain('password')
        ->and($profile)->not->toHaveKey('remember_token');
});

it('menampilkan "-" untuk nilai akademik yang kosong', function () {
    $student = hubStudent('231000000007', rptProgram('SI'));

    rptWeb($student, '/profil')->assertOk()
        ->assertSee('Telepon')
        ->assertSee('Tahun masuk')
        ->assertSee('-');
});
