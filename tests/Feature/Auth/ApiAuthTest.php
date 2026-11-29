<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost:8000']]);
});

it('API login mengembalikan profil, role, dan permission', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = makeStudentUser('210411100010');
    $user->assignRole('mahasiswa');

    $this->withHeaders(statefulHeaders())
        ->postJson('/api/v1/auth/login', ['login' => '210411100010', 'password' => TEST_PASSWORD])
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.roles.0', 'mahasiswa')
        ->assertJsonPath('data.profile.type', 'student')
        ->assertJsonPath('data.profile.nim', '210411100010')
        ->assertJsonPath('data.profile.study_program.code', 'SI')
        ->assertJsonMissingPath('data.password');
});

it('API login gagal mengembalikan 422 JSON dengan errors.login', function () {
    makeStudentUser('210411100011');

    $this->withHeaders(statefulHeaders())
        ->postJson('/api/v1/auth/login', ['login' => '210411100011', 'password' => 'salah'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('login');
});

it('API login memvalidasi input wajib', function () {
    $this->withHeaders(statefulHeaders())
        ->postJson('/api/v1/auth/login', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['login', 'password']);
});

it('GET /me memakai sesi hasil login', function () {
    $user = makeLecturerUser('0712345610');

    $this->actingAs($user, 'web')->withHeaders(statefulHeaders())
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.profile.type', 'lecturer')
        ->assertJsonPath('data.must_change_password', false);
});

it('API logout mengembalikan 204', function () {
    $user = makeStudentUser('210411100012');

    $this->actingAs($user, 'web')->withHeaders(statefulHeaders())
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();
});

it('login API dibatasi 5 kali per menit', function () {
    makeStudentUser('210411100013');

    foreach (range(1, 5) as $i) {
        $this->withHeaders(statefulHeaders())->postJson('/api/v1/auth/login', ['login' => '210411100013', 'password' => 'salah']);
    }

    $this->withHeaders(statefulHeaders())
        ->postJson('/api/v1/auth/login', ['login' => '210411100013', 'password' => 'salah'])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Terlalu banyak permintaan. Coba lagi beberapa saat.');
});
