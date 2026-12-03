<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

it('halaman admin menolak pengguna tanpa permission', function () {
    $mhs = makeStudentUser('220411100040');
    $mhs->assignRole('mahasiswa');

    $this->actingAs($mhs)->get('/admin/pengguna')->assertForbidden();
});

it('Super Admin melihat daftar pengguna', function () {
    $mhs = makeStudentUser('220411100041', ['name' => 'Citra Mahasiswa']);
    $mhs->assignRole('mahasiswa');

    $this->actingAs(makeSuperAdmin())->get('/admin/pengguna')
        ->assertOk()
        ->assertSee('Citra Mahasiswa')
        ->assertSee('220411100041');
});

it('menampilkan formulir tambah dan ubah', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100042');
    $mhs->assignRole('mahasiswa');

    $this->actingAs($admin)->get('/admin/pengguna/tambah')->assertOk()->assertSee('Buat akun');
    $this->actingAs($admin)->get("/admin/pengguna/{$mhs->id}/ubah")->assertOk()->assertSee('Simpan perubahan');
});

it('membuat akun lewat form dan menampilkan kata sandi sementara sekali', function () {
    $response = $this->actingAs(makeSuperAdmin())->post('/admin/pengguna', studentPayload());

    $response->assertRedirect('/admin/pengguna')
        ->assertSessionHas('temporary_password')
        ->assertSessionHas('temporary_for', 'baru@student.trunojoyo.ac.id');

    expect(User::where('email', 'baru@student.trunojoyo.ac.id')->exists())->toBeTrue();
});

it('menampilkan galat validasi pada form', function () {
    $this->actingAs(makeSuperAdmin())->from('/admin/pengguna/tambah')
        ->post('/admin/pengguna', studentPayload(['email' => 'budi@gmail.com']))
        ->assertRedirect('/admin/pengguna/tambah')
        ->assertSessionHasErrors('email');
});

it('mengubah, menghapus, dan memulihkan lewat form', function () {
    $admin = makeSuperAdmin();
    $mhs = makeStudentUser('220411100043');
    $mhs->assignRole('mahasiswa');

    $this->actingAs($admin)->put("/admin/pengguna/{$mhs->id}", ['name' => 'Diubah', 'is_active' => '1'])
        ->assertRedirect('/admin/pengguna');
    expect($mhs->fresh()->name)->toBe('Diubah');

    $this->actingAs($admin)->delete("/admin/pengguna/{$mhs->id}")->assertRedirect('/admin/pengguna');
    expect(User::find($mhs->id))->toBeNull();

    $this->actingAs($admin)->post("/admin/pengguna/{$mhs->id}/pulihkan")->assertRedirect('/admin/pengguna');
    expect(User::find($mhs->id))->not->toBeNull();
});

it('Admin Prodi hanya melihat pengguna pada prodinya di halaman admin', function () {
    $adminProdi = makeAdminProdi(studyProgram());

    $inScope = makeStudentUser('220411100044', ['name' => 'Dalam Cakupan']);
    $inScope->assignRole('mahasiswa');
    $outside = makeStudentUser('220411100045', ['name' => 'Luar Cakupan']);
    $outside->assignRole('mahasiswa');
    $outside->student->update(['study_program_id' => otherProgram()->id]);

    $this->actingAs($adminProdi)->get('/admin/pengguna')
        ->assertOk()
        ->assertSee('Dalam Cakupan')
        ->assertDontSee('Luar Cakupan');
});

it('halaman /admin/mahasiswa dan /admin/dosen otomatis memfilter role', function () {
    $mhs = makeStudentUser('220411100046', ['name' => 'Mhs Satu']);
    $mhs->assignRole('mahasiswa');
    $dosen = makeLecturerUser('0712345604', ['name' => 'Dosen Satu']);
    $dosen->assignRole('dosen');
    $admin = makeSuperAdmin();

    $this->actingAs($admin)->get('/admin/mahasiswa')->assertOk()->assertSee('Mhs Satu')->assertDontSee('Dosen Satu');
    $this->actingAs($admin)->get('/admin/dosen')->assertOk()->assertSee('Dosen Satu')->assertDontSee('Mhs Satu');
});
