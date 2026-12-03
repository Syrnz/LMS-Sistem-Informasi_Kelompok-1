<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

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

it('lupa sandi: respons sama untuk email terdaftar maupun tidak', function () {
    Notification::fake();
    $user = makeStudentUser('210411100025');

    $this->post('/forgot-password', ['email' => $user->email])
        ->assertSessionHas('status');
    $this->post('/forgot-password', ['email' => 'tidakada@kampus.test'])
        ->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class);
});

it('lupa sandi: akun nonaktif tidak menerima tautan', function () {
    Notification::fake();
    $user = makeStudentUser('210411100026', ['is_active' => false]);

    $this->post('/forgot-password', ['email' => $user->email]);

    Notification::assertNothingSent();
});

it('mengatur ulang kata sandi dengan token yang valid', function () {
    $user = makeStudentUser('210411100027', ['must_change_password' => true]);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'BaruLagi456',
        'password_confirmation' => 'BaruLagi456',
    ])->assertRedirect('/login');

    $user->refresh();
    expect(Hash::check('BaruLagi456', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse();
});

it('menolak token reset yang salah', function () {
    $user = makeStudentUser('210411100028');

    $this->from('/login')->post('/reset-password', [
        'token' => 'salah',
        'email' => $user->email,
        'password' => 'BaruLagi456',
        'password_confirmation' => 'BaruLagi456',
    ])->assertSessionHasErrors('email');
});
