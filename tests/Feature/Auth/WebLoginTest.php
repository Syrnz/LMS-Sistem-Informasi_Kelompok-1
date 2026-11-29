<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('login dengan email, tanpa peduli huruf besar/kecil', function () {
    $user = makeStudentUser(user: ['email' => 'budi@student.kampus.test']);

    $this->post('/login', ['login' => 'BUDI@Student.Kampus.test', 'password' => TEST_PASSWORD])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('login dengan NIM mahasiswa', function () {
    $user = makeStudentUser('210411100099');

    $this->post('/login', ['login' => '210411100099', 'password' => TEST_PASSWORD])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('login dengan NIDN dosen', function () {
    $user = makeLecturerUser('0712345699');

    $this->post('/login', ['login' => '0712345699', 'password' => TEST_PASSWORD])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
});

it('menolak kata sandi salah dengan pesan umum', function () {
    makeStudentUser('210411100001');

    $this->from('/login')->post('/login', ['login' => '210411100001', 'password' => 'salah'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => 'Email/NIM/NIDN atau kata sandi salah.']);

    $this->assertGuest();
});

it('pesan sama untuk akun yang tidak ada', function () {
    $this->from('/login')->post('/login', ['login' => '999999', 'password' => 'apapun'])
        ->assertSessionHasErrors(['login' => 'Email/NIM/NIDN atau kata sandi salah.']);
});

it('menolak akun nonaktif', function () {
    makeStudentUser('210411100002', ['is_active' => false]);

    $this->from('/login')->post('/login', ['login' => '210411100002', 'password' => TEST_PASSWORD])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('menolak akun yang sudah dihapus (soft delete)', function () {
    $user = makeStudentUser('210411100003');
    $user->delete();

    $this->from('/login')->post('/login', ['login' => '210411100003', 'password' => TEST_PASSWORD])
        ->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('mencatat login berhasil dan gagal ke audit_logs', function () {
    $user = makeStudentUser('210411100004');

    $this->post('/login', ['login' => '210411100004', 'password' => 'salah']);
    $this->post('/login', ['login' => '210411100004', 'password' => TEST_PASSWORD]);

    expect(DB::table('audit_logs')->where('action', 'auth.login_failed')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'auth.login')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('logout mengakhiri sesi', function () {
    $user = makeStudentUser('210411100005');

    $this->actingAs($user)->post('/logout')->assertRedirect('/login');

    $this->assertGuest();
});

it('halaman login menampilkan form', function () {
    $this->withoutVite()->get('/login')->assertOk()->assertSee('Email, NIM, atau NIDN');
});

it('pengguna yang sudah login tidak melihat halaman login', function () {
    $this->actingAs(User::factory()->create())->get('/login')->assertRedirect();
});
