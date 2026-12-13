<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('memasang CSP Report-Only saat mode report-only dan tidak pernah enforce', function () {
    config(['security.csp.mode' => 'report-only']);

    $response = $this->get('/')->assertOk();

    $csp = $response->headers->get('Content-Security-Policy-Report-Only');
    expect($csp)->toBeString()->toContain("default-src 'self'")
        ->toContain('https://www.google.com/recaptcha/')
        ->toContain('https://*.supabase.co')
        ->toContain("frame-ancestors 'self'")
        ->and($response->headers->get('Content-Security-Policy'))->toBeNull();
});

it('tidak memasang header CSP saat mode off', function () {
    config(['security.csp.mode' => 'off']);

    $response = $this->get('/')->assertOk();

    expect($response->headers->get('Content-Security-Policy-Report-Only'))->toBeNull()
        ->and($response->headers->get('Content-Security-Policy'))->toBeNull();
});

it('mengembalikan health 200 dengan pemeriksaan database, cache, dan sessions', function () {
    $this->get('/health')->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', true)
        ->assertJsonPath('checks.cache', true)
        ->assertJsonPath('checks.sessions', true)
        ->assertJsonMissingPath('host');
});

it('mengembalikan health 503 saat database tidak dapat dijangkau', function () {
    $original = DB::getFacadeRoot();
    DB::swap(new class
    {
        public function select(): void
        {
            throw new RuntimeException('db down');
        }

        public function table(): void
        {
            throw new RuntimeException('db down');
        }
    });

    try {
        $this->get('/health')->assertStatus(503)
            ->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('checks.database', false);
    } finally {
        DB::swap($original);
    }
});

it('menampilkan halaman error Indonesia untuk permintaan web', function () {
    $pages = [
        401 => '/sec-401',
        403 => '/sec-403',
        419 => '/sec-419',
        429 => '/sec-429',
        500 => '/sec-500',
        503 => '/sec-503',
    ];

    foreach ($pages as $code => $uri) {
        Route::middleware('web')->get($uri, fn () => abort($code));
    }

    foreach ($pages as $code => $uri) {
        $this->get($uri)->assertStatus($code)
            ->assertSee('Kembali ke Beranda')
            ->assertDontSee('Exception')
            ->assertDontSee('SQLSTATE');
    }

    $this->get('/sec-419')->assertSee('Masuk kembali');
    $this->get('/sec-403')->assertSee('Akses Ditolak');
    $this->get('/sec-500')->assertSee('Terjadi kesalahan pada server');
});

it('menampilkan 404 Indonesia untuk web dan tetap JSON untuk API', function () {
    $this->get('/halaman-tidak-ada')->assertNotFound()
        ->assertSee('Halaman Tidak Ditemukan')
        ->assertDontSee('Not Found');

    $this->getJson('/api/v1/tidak-ada')->assertNotFound()
        ->assertJsonPath('message', 'Data atau endpoint tidak ditemukan.');
});

it('tidak mengecualikan route web mana pun dari CSRF', function () {
    $middleware = app(VerifyCsrfToken::class);
    $property = new ReflectionProperty($middleware, 'except');
    $property->setAccessible(true);

    expect($property->getValue($middleware))->toBe([]);
});

it('menyediakan halaman error 404 yang memakai layout dan tanpa detail teknis', function () {
    $html = view('errors.404')->render();

    expect($html)->toContain('Halaman Tidak Ditemukan')
        ->not->toContain('Exception')
        ->not->toContain('stack');
});
