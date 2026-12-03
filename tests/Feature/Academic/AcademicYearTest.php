<?php

use App\Models\AcademicYear;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function yearPayload(array $override = []): array
{
    return $override + ['name' => '2025/2026', 'start_date' => '2025-08-01', 'end_date' => '2026-07-31'];
}

it('Admin Prodi dapat membuat tahun akademik', function () {
    asAcademic(makeAdminProdi(studyProgram()))->postJson('/api/v1/academic-years', yearPayload())
        ->assertCreated()
        ->assertJsonPath('data.name', '2025/2026')
        ->assertJsonPath('data.start_date', '2025-08-01')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.semesters_count', 0);

    expect(DB::table('audit_logs')->where('action', 'academic_year.created')->exists())->toBeTrue();
});

it('menolak pengguna tanpa permission manage academic data', function () {
    $mhs = makeStudentUser('220411100090');
    $mhs->assignRole('mahasiswa');

    asAcademic($mhs)->postJson('/api/v1/academic-years', yearPayload())->assertForbidden();
    asAcademic($mhs)->getJson('/api/v1/academic-years')->assertForbidden();
});

it('memvalidasi nama, format tanggal, urutan tanggal, dan nama ganda', function () {
    $admin = makeSuperAdmin();

    asAcademic($admin)->postJson('/api/v1/academic-years', yearPayload(['name' => '2025/2027']))
        ->assertStatus(422)->assertJsonValidationErrors('name');
    asAcademic($admin)->postJson('/api/v1/academic-years', yearPayload(['name' => '25/26']))
        ->assertStatus(422)->assertJsonValidationErrors('name');
    asAcademic($admin)->postJson('/api/v1/academic-years', yearPayload(['start_date' => '01-08-2025']))
        ->assertStatus(422)->assertJsonValidationErrors('start_date');
    asAcademic($admin)->postJson('/api/v1/academic-years', yearPayload(['end_date' => '2025-07-31']))
        ->assertStatus(422)->assertJsonValidationErrors('end_date');

    academicYearFixture();
    asAcademic($admin)->postJson('/api/v1/academic-years', yearPayload())
        ->assertStatus(422)->assertJsonValidationErrors('name');
});

it('mengaktifkan satu tahun akademik menonaktifkan yang lain beserta semester aktifnya', function () {
    $a = academicYearFixture(['is_active' => true]);
    $semesterA = semesterFixture($a, ['is_active' => true]);
    $b = academicYearFixture(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31']);

    asAcademic(makeSuperAdmin())->postJson("/api/v1/academic-years/{$b->id}/activate")
        ->assertOk()->assertJsonPath('data.is_active', true);

    expect($a->fresh()->is_active)->toBeFalse()
        ->and($semesterA->fresh()->is_active)->toBeFalse()
        ->and($b->fresh()->is_active)->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'academic_year.activated')->exists())->toBeTrue();
});

it('menonaktifkan tahun akademik ikut menonaktifkan semesternya', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);

    asAcademic(makeSuperAdmin())->putJson("/api/v1/academic-years/{$year->id}", ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);

    expect($year->fresh()->is_active)->toBeFalse()->and($semester->fresh()->is_active)->toBeFalse();
});

it('mengubah nama tahun akademik memperbarui nama semesternya', function () {
    $year = academicYearFixture();
    $semester = semesterFixture($year);

    asAcademic(makeSuperAdmin())->putJson("/api/v1/academic-years/{$year->id}", ['name' => '2030/2031'])
        ->assertOk()->assertJsonPath('data.name', '2030/2031');

    expect($semester->fresh()->name)->toBe('Ganjil 2030/2031');
});

it('menolak rentang tanggal baru yang mengeluarkan semester yang sudah ada', function () {
    $year = academicYearFixture();
    semesterFixture($year); // 2025-08-01 s.d. 2026-01-31

    asAcademic(makeSuperAdmin())->putJson("/api/v1/academic-years/{$year->id}", ['end_date' => '2025-12-31'])
        ->assertStatus(422)->assertJsonValidationErrors('start_date');

    // memperluas rentang tetap boleh
    asAcademic(makeSuperAdmin())->putJson("/api/v1/academic-years/{$year->id}", ['end_date' => '2026-08-31'])->assertOk();
});

it('menghapus tahun akademik kosong, tetapi menolak yang masih punya semester', function () {
    $admin = makeSuperAdmin();
    $withSemester = academicYearFixture();
    semesterFixture($withSemester);
    $empty = academicYearFixture(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31']);

    asAcademic($admin)->deleteJson("/api/v1/academic-years/{$withSemester->id}")
        ->assertStatus(422)->assertJsonValidationErrors('academic_year');

    asAcademic($admin)->deleteJson("/api/v1/academic-years/{$empty->id}")->assertNoContent();
    expect(AcademicYear::find($empty->id))->toBeNull();
});

it('memfilter daftar tahun akademik dengan kata kunci', function () {
    academicYearFixture();
    academicYearFixture(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31']);

    $response = asAcademic(makeSuperAdmin())->getJson('/api/v1/academic-years?q=2026/2027')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.name'))->toBe('2026/2027')
        ->and($response->json('meta.total'))->toBe(1);
});

it('database menolak dua tahun akademik aktif sekaligus', function () {
    academicYearFixture(['is_active' => true]);

    expect(fn () => academicYearFixture(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31', 'is_active' => true]))
        ->toThrow(QueryException::class);
});

it('mengelola tahun akademik lewat halaman web', function () {
    $admin = makeSuperAdmin();
    $year = academicYearFixture();

    $this->actingAs($admin)->get('/admin/tahun-akademik')->assertOk()->assertSee('2025/2026');
    $this->actingAs($admin)->get('/admin/tahun-akademik/tambah')->assertOk()->assertSee('Buat tahun akademik');
    $this->actingAs($admin)->get("/admin/tahun-akademik/{$year->id}/ubah")->assertOk()->assertSee('Simpan perubahan');

    $this->actingAs($admin)->post('/admin/tahun-akademik', yearPayload(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31', 'is_active' => '1']))
        ->assertRedirect(route('admin.academic-years.index'));
    expect(AcademicYear::where('name', '2026/2027')->first()->is_active)->toBeTrue();

    $this->actingAs($admin)->post("/admin/tahun-akademik/{$year->id}/aktifkan")->assertRedirect(route('admin.academic-years.index'));
    expect($year->fresh()->is_active)->toBeTrue()
        ->and(AcademicYear::where('name', '2026/2027')->first()->is_active)->toBeFalse();

    semesterFixture($year);
    $this->actingAs($admin)->from('/admin/tahun-akademik')->delete("/admin/tahun-akademik/{$year->id}")
        ->assertRedirect('/admin/tahun-akademik')
        ->assertSessionHasErrors('academic_year');
});
