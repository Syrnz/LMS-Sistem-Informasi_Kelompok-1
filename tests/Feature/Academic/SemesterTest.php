<?php

use App\Models\Semester;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function semesterPayload($year, array $override = []): array
{
    return $override + ['academic_year_id' => $year->id, 'code' => 'ganjil', 'start_date' => '2025-08-01', 'end_date' => '2026-01-31'];
}

function secondYear()
{
    return academicYearFixture(['name' => '2026/2027', 'start_date' => '2026-08-01', 'end_date' => '2027-07-31']);
}

it('membuat semester dengan nama otomatis dari jenis dan tahun akademik', function () {
    $year = academicYearFixture();

    asAcademic(makeSuperAdmin())->postJson('/api/v1/semesters', semesterPayload($year))
        ->assertCreated()
        ->assertJsonPath('data.name', 'Ganjil 2025/2026')
        ->assertJsonPath('data.academic_year', '2025/2026')
        ->assertJsonPath('data.is_active', false);

    expect(DB::table('audit_logs')->where('action', 'semester.created')->exists())->toBeTrue();
});

it('menolak semester di luar rentang tahun akademik atau dengan tanggal terbalik', function () {
    $year = academicYearFixture();
    $admin = makeSuperAdmin();

    asAcademic($admin)->postJson('/api/v1/semesters', semesterPayload($year, ['start_date' => '2025-07-01']))
        ->assertStatus(422)->assertJsonValidationErrors('start_date');
    asAcademic($admin)->postJson('/api/v1/semesters', semesterPayload($year, ['end_date' => '2026-08-31']))
        ->assertStatus(422)->assertJsonValidationErrors('start_date');
    asAcademic($admin)->postJson('/api/v1/semesters', semesterPayload($year, ['end_date' => '2025-08-01']))
        ->assertStatus(422)->assertJsonValidationErrors('end_date');
});

it('menolak jenis semester ganda dalam satu tahun akademik, tetapi boleh di tahun lain', function () {
    $year = academicYearFixture();
    $other = secondYear();
    semesterFixture($year);
    $admin = makeSuperAdmin();

    asAcademic($admin)->postJson('/api/v1/semesters', semesterPayload($year))
        ->assertStatus(422)->assertJsonValidationErrors('code');

    asAcademic($admin)->postJson('/api/v1/semesters', semesterPayload($other, ['start_date' => '2026-08-01', 'end_date' => '2027-01-31']))
        ->assertCreated();
});

it('menolak jenis semester yang tidak dikenal', function () {
    asAcademic(makeSuperAdmin())->postJson('/api/v1/semesters', semesterPayload(academicYearFixture(), ['code' => 'trimester']))
        ->assertStatus(422)->assertJsonValidationErrors('code');
});

it('mengaktifkan semester menonaktifkan semester lain dan memindahkan tahun akademik aktif', function () {
    $a = academicYearFixture(['is_active' => true]);
    $semesterA = semesterFixture($a, ['is_active' => true]);
    $b = secondYear();
    $semesterB = semesterFixture($b, ['start_date' => '2026-08-01', 'end_date' => '2027-01-31']);

    asAcademic(makeSuperAdmin())->postJson("/api/v1/semesters/{$semesterB->id}/activate")
        ->assertOk()->assertJsonPath('data.is_active', true);

    expect($semesterA->fresh()->is_active)->toBeFalse()
        ->and($a->fresh()->is_active)->toBeFalse()
        ->and($semesterB->fresh()->is_active)->toBeTrue()
        ->and($b->fresh()->is_active)->toBeTrue();
});

it('membuat semester langsung aktif ikut mengaktifkan tahun akademiknya', function () {
    $year = academicYearFixture();

    asAcademic(makeSuperAdmin())->postJson('/api/v1/semesters', semesterPayload($year, ['is_active' => true]))
        ->assertCreated()->assertJsonPath('data.is_active', true);

    expect($year->fresh()->is_active)->toBeTrue();
});

it('semester yang sudah punya kelas: jenis dan tahun terkunci, tanggal tetap boleh diubah, tidak bisa dihapus', function () {
    $year = academicYearFixture();
    $semester = semesterFixture($year);
    offeringFixture($semester);
    $admin = makeSuperAdmin();

    asAcademic($admin)->putJson("/api/v1/semesters/{$semester->id}", ['code' => 'genap'])
        ->assertStatus(422)->assertJsonValidationErrors('code');

    asAcademic($admin)->putJson("/api/v1/semesters/{$semester->id}", ['start_date' => '2025-09-01'])
        ->assertOk()->assertJsonPath('data.start_date', '2025-09-01');

    asAcademic($admin)->deleteJson("/api/v1/semesters/{$semester->id}")
        ->assertStatus(422)->assertJsonValidationErrors('semester');

    expect(Semester::find($semester->id))->not->toBeNull();
});

it('menghapus semester yang belum punya kelas', function () {
    $semester = semesterFixture(academicYearFixture());

    asAcademic(makeSuperAdmin())->deleteJson("/api/v1/semesters/{$semester->id}")->assertNoContent();

    expect(Semester::find($semester->id))->toBeNull();
});

it('memindahkan semester ke tahun akademik lain memperbarui namanya', function () {
    $semester = semesterFixture(academicYearFixture());
    $other = secondYear();

    asAcademic(makeSuperAdmin())->putJson("/api/v1/semesters/{$semester->id}", [
        'academic_year_id' => $other->id, 'start_date' => '2026-08-01', 'end_date' => '2027-01-31',
    ])->assertOk()->assertJsonPath('data.name', 'Ganjil 2026/2027');
});

it('memfilter daftar semester berdasarkan tahun akademik', function () {
    $a = academicYearFixture();
    semesterFixture($a);
    $b = secondYear();
    semesterFixture($b, ['start_date' => '2026-08-01', 'end_date' => '2027-01-31']);

    $response = asAcademic(makeSuperAdmin())->getJson("/api/v1/semesters?academic_year_id={$b->id}")->assertOk();

    expect($response->json('data'))->toHaveCount(1)->and($response->json('data.0.academic_year'))->toBe('2026/2027');
});

it('menolak pengguna tanpa permission manage academic data', function () {
    $mhs = makeStudentUser('220411100091');
    $mhs->assignRole('mahasiswa');

    asAcademic($mhs)->getJson('/api/v1/semesters')->assertForbidden();
});

it('mengelola semester lewat halaman web', function () {
    $admin = makeSuperAdmin();

    // belum ada tahun akademik: formulir menampilkan petunjuk
    $this->actingAs($admin)->get('/admin/semester/tambah')->assertOk()->assertSee('Belum ada tahun akademik');

    $year = academicYearFixture();
    $semester = semesterFixture($year);

    $this->actingAs($admin)->get('/admin/semester')->assertOk()->assertSee('Ganjil 2025/2026');
    $this->actingAs($admin)->get("/admin/semester?academic_year_id={$year->id}")->assertOk()->assertSee('Ganjil 2025/2026');
    $this->actingAs($admin)->get("/admin/semester/{$semester->id}/ubah")->assertOk()->assertSee('Simpan perubahan');

    $this->actingAs($admin)->post('/admin/semester', semesterPayload($year, ['code' => 'genap', 'start_date' => '2026-02-01', 'end_date' => '2026-07-31', 'is_active' => '0']))
        ->assertRedirect(route('admin.semesters.index'));
    expect(Semester::where('code', 'genap')->first()->name)->toBe('Genap 2025/2026');

    $this->actingAs($admin)->post("/admin/semester/{$semester->id}/aktifkan")->assertRedirect(route('admin.semesters.index'));
    expect($semester->fresh()->is_active)->toBeTrue()->and($year->fresh()->is_active)->toBeTrue();
});
