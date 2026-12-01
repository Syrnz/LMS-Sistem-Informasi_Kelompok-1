<?php

use App\Models\StudyProgram;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function programPayload(array $override = []): array
{
    return $override + ['code' => 'ti', 'name' => 'Teknik Informatika', 'degree_level' => 'S1', 'faculty_name' => 'Fakultas Teknik'];
}

it('Super Admin membuat prodi lewat API dan kode dijadikan huruf besar', function () {
    asAcademic(makeSuperAdmin())->postJson('/api/v1/study-programs', programPayload())
        ->assertCreated()
        ->assertJsonPath('data.code', 'TI')
        ->assertJsonPath('data.degree_level', 'S1')
        ->assertJsonPath('data.is_active', true);

    expect(StudyProgram::where('code', 'TI')->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'study_program.created')->exists())->toBeTrue();
});

it('Admin Prodi tidak boleh mengelola prodi tetapi tetap dapat memuat daftar untuk dropdown', function () {
    $admin = makeAdminProdi(studyProgram());

    asAcademic($admin)->postJson('/api/v1/study-programs', programPayload())->assertForbidden();

    asAcademic($admin)->getJson('/api/v1/study-programs')->assertOk()->assertJsonPath('data.0.code', 'SI');
});

it('menolak kode ganda, kode berformat salah, dan jenjang tidak dikenal', function () {
    studyProgram(); // SI
    $admin = makeSuperAdmin();

    asAcademic($admin)->postJson('/api/v1/study-programs', programPayload(['code' => 'si']))
        ->assertStatus(422)->assertJsonValidationErrors('code');
    asAcademic($admin)->postJson('/api/v1/study-programs', programPayload(['code' => 'T I']))
        ->assertStatus(422)->assertJsonValidationErrors('code');
    asAcademic($admin)->postJson('/api/v1/study-programs', programPayload(['degree_level' => 'S9']))
        ->assertStatus(422)->assertJsonValidationErrors('degree_level');
});

it('mengubah dan menonaktifkan prodi, kode sendiri tidak dianggap ganda', function () {
    $program = studyProgram();

    asAcademic(makeSuperAdmin())->putJson("/api/v1/study-programs/{$program->id}", [
        'code' => 'SI', 'name' => 'Sistem Informasi (Baru)', 'is_active' => false,
    ])->assertOk()->assertJsonPath('data.name', 'Sistem Informasi (Baru)')->assertJsonPath('data.is_active', false);

    expect($program->fresh()->is_active)->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'study_program.updated')->exists())->toBeTrue();
});

it('menghapus prodi kosong, tetapi menolak prodi yang masih dipakai', function () {
    $admin = makeSuperAdmin();
    $empty = StudyProgram::create(['code' => 'XX', 'name' => 'Kosong', 'degree_level' => 'D3']);

    asAcademic($admin)->deleteJson("/api/v1/study-programs/{$empty->id}")->assertNoContent();
    expect(StudyProgram::find($empty->id))->toBeNull();

    makeStudentUser('220411100501'); // memakai prodi SI

    $response = asAcademic($admin)->deleteJson('/api/v1/study-programs/'.studyProgram()->id)
        ->assertStatus(422)->assertJsonValidationErrors('study_program');

    expect($response->json('errors.study_program.0'))->toContain('1 mahasiswa')
        ->and(StudyProgram::where('code', 'SI')->exists())->toBeTrue();
});

it('halaman prodi hanya untuk Super Admin', function () {
    $this->actingAs(makeAdminProdi(studyProgram()))->get('/admin/prodi')->assertForbidden();
});

it('Super Admin mengelola prodi lewat halaman web', function () {
    $admin = makeSuperAdmin();
    $program = studyProgram();

    $this->actingAs($admin)->get('/admin/prodi')->assertOk()->assertSee('Sistem Informasi');
    $this->actingAs($admin)->get('/admin/prodi/tambah')->assertOk()->assertSee('Buat prodi');
    $this->actingAs($admin)->get("/admin/prodi/{$program->id}/ubah")->assertOk()->assertSee('Simpan perubahan');

    $this->actingAs($admin)->post('/admin/prodi', programPayload(['is_active' => '1']))
        ->assertRedirect(route('admin.study-programs.index'));
    expect(StudyProgram::where('code', 'TI')->exists())->toBeTrue();

    // prodi yang dipakai: dihapus ditolak dengan pesan kesalahan
    makeStudentUser('220411100502');
    $this->actingAs($admin)->from('/admin/prodi')->delete("/admin/prodi/{$program->id}")
        ->assertRedirect('/admin/prodi')
        ->assertSessionHasErrors('study_program');
});
