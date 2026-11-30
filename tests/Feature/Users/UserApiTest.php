<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
});

function asUser(User $user)
{
    return test()->actingAs($user, 'web')->withHeaders(statefulHeaders());
}

it('menolak pengguna tanpa permission manage users', function () {
    $mhs = makeStudentUser('220411100090');
    $mhs->assignRole('mahasiswa');

    asUser($mhs)->getJson('/api/v1/users')->assertForbidden()
        ->assertJsonPath('message', 'Anda tidak memiliki akses untuk tindakan ini.');
});

it('Super Admin membuat mahasiswa dengan kata sandi sementara', function () {
    $response = asUser(makeSuperAdmin())->postJson('/api/v1/users', studentPayload())
        ->assertCreated()
        ->assertJsonPath('data.email', 'baru@student.trunojoyo.ac.id')
        ->assertJsonPath('data.profile.nim', '220411100001')
        ->assertJsonPath('data.roles.0', 'mahasiswa')
        ->assertJsonPath('data.must_change_password', true);

    $temporary = $response->json('meta.temporary_password');
    $user = User::where('email', 'baru@student.trunojoyo.ac.id')->first();

    expect($temporary)->toBeString()->toHaveLength(12)
        ->and(Hash::check($temporary, $user->password))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'user.created')->exists())->toBeTrue();
});

it('menyimpan email dalam huruf kecil', function () {
    asUser(makeSuperAdmin())->postJson('/api/v1/users', studentPayload(['email' => 'Baru@Student.Trunojoyo.AC.ID']))
        ->assertCreated()
        ->assertJsonPath('data.email', 'baru@student.trunojoyo.ac.id');
});

it('hanya menerima email kampus', function () {
    asUser(makeSuperAdmin())->postJson('/api/v1/users', studentPayload(['email' => 'budi@gmail.com']))
        ->assertStatus(422)->assertJsonValidationErrors('email');
});

it('menolak NIM dan email ganda, tetapi mengizinkan email akun yang sudah dihapus', function () {
    $admin = makeSuperAdmin();
    asUser($admin)->postJson('/api/v1/users', studentPayload())->assertCreated();

    asUser($admin)->postJson('/api/v1/users', studentPayload(['email' => 'lain@student.trunojoyo.ac.id']))
        ->assertStatus(422)->assertJsonValidationErrors('nim');
    asUser($admin)->postJson('/api/v1/users', studentPayload(['nim' => '220411100002']))
        ->assertStatus(422)->assertJsonValidationErrors('email');

    User::where('email', 'baru@student.trunojoyo.ac.id')->first()->delete();

    asUser($admin)->postJson('/api/v1/users', studentPayload(['nim' => '220411100002']))->assertCreated();
});

it('menolak kombinasi role dan profil yang tidak konsisten', function () {
    asUser(makeSuperAdmin())->postJson('/api/v1/users', studentPayload(['profile_type' => 'lecturer', 'nidn' => '0712345601']))
        ->assertStatus(422)->assertJsonValidationErrors('profile_type');
});

it('Admin Prodi wajib punya cakupan prodi saat dibuat Super Admin', function () {
    $admin = makeSuperAdmin();

    asUser($admin)->postJson('/api/v1/users', [
        'name' => 'Admin Baru',
        'email' => 'adm@trunojoyo.ac.id',
        'roles' => ['admin_prodi'],
        'profile_type' => 'none',
    ])->assertStatus(422)->assertJsonValidationErrors('scope_study_program_ids');

    asUser($admin)->postJson('/api/v1/users', [
        'name' => 'Admin Baru',
        'email' => 'adm@trunojoyo.ac.id',
        'roles' => ['admin_prodi'],
        'profile_type' => 'none',
        'scope_study_program_ids' => [studyProgram()->id],
    ])->assertCreated()->assertJsonPath('data.managed_study_program_ids.0', studyProgram()->id);
});

it('Admin Prodi hanya dapat membuat mahasiswa/dosen pada prodinya', function () {
    $si = studyProgram();
    $ti = otherProgram();
    $adminProdi = makeAdminProdi($si);

    asUser($adminProdi)->postJson('/api/v1/users', studentPayload())->assertCreated();

    asUser($adminProdi)->postJson('/api/v1/users', studentPayload([
        'email' => 'x@student.trunojoyo.ac.id',
        'nim' => '220411100077',
        'study_program_id' => $ti->id,
    ]))->assertStatus(422)->assertJsonValidationErrors('study_program_id');

    asUser($adminProdi)->postJson('/api/v1/users', [
        'name' => 'Penyusup',
        'email' => 'p@trunojoyo.ac.id',
        'roles' => ['super_admin'],
        'profile_type' => 'none',
    ])->assertStatus(422)->assertJsonValidationErrors('roles.0');
});

it('Admin Prodi hanya melihat akun pada cakupannya', function () {
    $si = studyProgram();
    $ti = otherProgram();
    $adminProdi = makeAdminProdi($si);

    makeStudentUser('220411100010');
    $other = makeStudentUser('220411100011');
    $other->student->update(['study_program_id' => $ti->id]);

    $response = asUser($adminProdi)->getJson('/api/v1/users')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.profile.nim'))->toBe('220411100010')
        ->and($response->json('meta.total'))->toBe(1);
});

it('Admin Prodi tidak boleh membuka/mengubah akun di luar cakupan atau akun administratif', function () {
    $adminProdi = makeAdminProdi(studyProgram());

    $outside = makeStudentUser('220411100012');
    $outside->student->update(['study_program_id' => otherProgram()->id]);

    $kaprodi = makeLecturerUser('0712345602');
    $kaprodi->assignRole(['dosen', 'kaprodi']);

    asUser($adminProdi)->getJson("/api/v1/users/{$outside->id}")->assertForbidden();
    asUser($adminProdi)->putJson("/api/v1/users/{$outside->id}", ['name' => 'X'])->assertForbidden();
    asUser($adminProdi)->putJson("/api/v1/users/{$kaprodi->id}", ['name' => 'X'])->assertForbidden();
    asUser($adminProdi)->deleteJson("/api/v1/users/{$outside->id}")->assertForbidden();
});

it('memfilter dan mencari pengguna', function () {
    $admin = makeSuperAdmin();
    $a = makeStudentUser('220411100020', ['name' => 'Ani Wijaya']);
    $a->assignRole('mahasiswa');
    $d = makeLecturerUser('0712345603', ['name' => 'Budi Dosen']);
    $d->assignRole('dosen');

    expect(asUser($admin)->getJson('/api/v1/users?q=220411100020')->json('data'))->toHaveCount(1)
        ->and(asUser($admin)->getJson('/api/v1/users?q=0712345603')->json('data'))->toHaveCount(1)
        ->and(asUser($admin)->getJson('/api/v1/users?role=dosen')->json('data'))->toHaveCount(1)
        ->and(asUser($admin)->getJson('/api/v1/users?q=ani')->json('data.0.name'))->toBe('Ani Wijaya');
});

it('mengubah data akun dan profil', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100030');
    $mhs->assignRole('mahasiswa');

    asUser($admin)->putJson("/api/v1/users/{$mhs->id}", ['name' => 'Nama Baru', 'phone' => '0812345', 'profile_status' => 'graduated'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nama Baru')
        ->assertJsonPath('data.profile.phone', '0812345')
        ->assertJsonPath('data.profile.status', 'graduated');

    expect($mhs->student->fresh()->full_name)->toBe('Nama Baru');
});

it('menonaktifkan akun memutus sesi dan token', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100031');
    $mhs->assignRole('mahasiswa');
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $mhs->id, 'payload' => 'x', 'last_activity' => time()]);
    $mhs->createToken('uji');

    asUser($admin)->putJson("/api/v1/users/{$mhs->id}", ['is_active' => false])->assertOk();

    expect(DB::table('sessions')->where('user_id', $mhs->id)->count())->toBe(0)
        ->and($mhs->tokens()->count())->toBe(0)
        ->and($mhs->fresh()->is_active)->toBeFalse();
});

it('admin tidak dapat menonaktifkan atau menghapus akunnya sendiri', function () {
    $admin = makeSuperAdmin();

    asUser($admin)->putJson("/api/v1/users/{$admin->id}", ['is_active' => false])
        ->assertStatus(422)->assertJsonValidationErrors('is_active');
    asUser($admin)->deleteJson("/api/v1/users/{$admin->id}")->assertForbidden();
});

it('role mahasiswa/dosen tidak dapat ditukar pada akun yang sudah ada', function () {
    $mhs = makeStudentUser('220411100032');
    $mhs->assignRole('mahasiswa');

    asUser(makeSuperAdmin())->putJson("/api/v1/users/{$mhs->id}", ['roles' => ['dosen']])
        ->assertStatus(422)->assertJsonValidationErrors('roles');
});

it('menghapus (soft delete) lalu memulihkan akun', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100033');
    $mhs->assignRole('mahasiswa');

    asUser($admin)->deleteJson("/api/v1/users/{$mhs->id}")->assertNoContent();
    expect(User::find($mhs->id))->toBeNull();

    expect(asUser($admin)->getJson('/api/v1/users?trashed=only')->json('data'))->toHaveCount(1);

    asUser($admin)->postJson("/api/v1/users/{$mhs->id}/restore")->assertOk();
    expect(User::find($mhs->id))->not->toBeNull();
});

it('mereset kata sandi: sandi lama tidak berlaku dan wajib ganti lagi', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100034');
    $mhs->assignRole('mahasiswa');

    $response = asUser($admin)->postJson("/api/v1/users/{$mhs->id}/reset-password")->assertOk();
    $temporary = $response->json('meta.temporary_password');

    $mhs->refresh();
    expect(Hash::check(TEST_PASSWORD, $mhs->password))->toBeFalse()
        ->and(Hash::check($temporary, $mhs->password))->toBeTrue()
        ->and($mhs->must_change_password)->toBeTrue();
});

it('daftar prodi untuk dropdown: Super Admin melihat semua prodi', function () {
    studyProgram();
    otherProgram();

    $response = asUser(makeSuperAdmin())->getJson('/api/v1/study-programs')->assertOk();

    expect($response->json('data'))->toHaveCount(2);
});

it('daftar prodi untuk dropdown: Admin Prodi hanya melihat prodi dalam cakupannya', function () {
    $si = studyProgram();
    otherProgram();

    $response = asUser(makeAdminProdi($si))->getJson('/api/v1/study-programs')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.code'))->toBe('SI');
});
