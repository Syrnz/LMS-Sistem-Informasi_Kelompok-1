<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

it('mengalihkan akun must_change_password ke halaman ganti sandi', function () {
    $user = makeStudentUser('210411100020', ['must_change_password' => true]);

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/password/change');
});

it('API /me tetap bisa diakses akun must_change_password', function () {
    config(['sanctum.stateful' => ['localhost:8000']]);
    $user = makeStudentUser('210411100021', ['must_change_password' => true]);

    $this->actingAs($user, 'web')->withHeaders(statefulHeaders())
        ->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.must_change_password', true);
});

it('mengganti kata sandi dan melepas kewajiban ganti sandi', function () {
    $user = makeStudentUser('210411100022', ['must_change_password' => true]);

    $this->actingAs($user)->put('/password/change', [
        'current_password' => TEST_PASSWORD,
        'password' => 'BaruLagi456',
        'password_confirmation' => 'BaruLagi456',
    ])->assertRedirect('/dashboard');

    $user->refresh();
    expect(Hash::check('BaruLagi456', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse();
});

it('menolak kata sandi saat ini yang salah dan sandi lemah', function () {
    $user = makeStudentUser('210411100023');

    $this->actingAs($user)->from('/password/change')->put('/password/change', [
        'current_password' => 'salah',
        'password' => 'lemah',
        'password_confirmation' => 'lemah',
    ])->assertSessionHasErrors(['current_password', 'password']);
});

it('API mengganti kata sandi', function () {
    config(['sanctum.stateful' => ['localhost:8000']]);
    $user = makeStudentUser('210411100024');

    $this->actingAs($user, 'web')->withHeaders(statefulHeaders())
        ->putJson('/api/v1/me/password', [
            'current_password' => TEST_PASSWORD,
            'password' => 'BaruLagi456',
            'password_confirmation' => 'BaruLagi456',
        ])->assertOk();

    expect(Hash::check('BaruLagi456', $user->fresh()->password))->toBeTrue();
});

it('tidak lagi menyediakan alur lupa kata sandi berbasis email', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'siapa@kampus.test'])->assertNotFound();
});

it('menampilkan petunjuk reset lewat Admin Prodi di halaman login', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Datang ke ruang Admin Prodi', false)
        ->assertSee('KTM/KTP', false);
});
