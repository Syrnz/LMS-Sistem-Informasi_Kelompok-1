<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'services.recaptcha.enabled' => true,
        'services.recaptcha.site_key' => 'test-site-key',
        'services.recaptcha.secret_key' => 'test-secret-key',
    ]);
});

it('menolak login web ketika token recaptcha kosong', function (): void {
    $user = makeStudentUser('210411109001');

    $response = $this->from('/login')->post('/login', [
        'login' => $user->email,
        'password' => TEST_PASSWORD,
    ]);

    $response->assertRedirect('/login');
    $response->assertSessionHasErrors([
        'g-recaptcha-response' => 'Silakan centang reCAPTCHA terlebih dahulu.',
    ]);
    $this->assertGuest();
    Http::assertNothingSent();
});

it('menolak login web ketika verifikasi recaptcha gagal', function (): void {
    $user = makeStudentUser('210411109002');

    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ], 200),
    ]);

    $response = $this->from('/login')->post('/login', [
        'login' => $user->email,
        'password' => TEST_PASSWORD,
        'g-recaptcha-response' => 'token-tidak-valid',
    ]);

    $response->assertRedirect('/login');
    $response->assertSessionHasErrors([
        'g-recaptcha-response' => 'Verifikasi reCAPTCHA gagal. Silakan coba lagi.',
    ]);
    $this->assertGuest();

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'token-tidak-valid';
    });
});

it('mengizinkan login web ketika verifikasi recaptcha sukses', function (): void {
    $user = makeStudentUser('210411109003');

    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true,
        ], 200),
    ]);

    $response = $this->post('/login', [
        'login' => $user->email,
        'password' => TEST_PASSWORD,
        'g-recaptcha-response' => 'token-valid',
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);

    Http::assertSentCount(1);
});

it('tetap mengizinkan login api tanpa token recaptcha', function (): void {
    $user = makeStudentUser('210411109004');

    $response = $this->withHeaders(statefulHeaders())->postJson('/api/v1/auth/login', [
        'login' => $user->email,
        'password' => TEST_PASSWORD,
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.id', $user->id);
    $this->assertAuthenticatedAs($user);
    Http::assertNothingSent();
});
