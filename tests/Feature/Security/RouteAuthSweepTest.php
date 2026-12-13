<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Daftar allowlist route publik. Setiap entri diberi alasan.
 * Route di luar daftar ini wajib menolak tamu (web: redirect login, API: 401).
 *
 * @return array<int, string> prefix path
 */
function sweepPublicPrefixes(): array
{
    return [
        '',                 // landing page prodi (publik)
        'login',            // halaman & proses login
        'media-publik',     // gambar samping/poster landing (publik terbatas + throttle)
        'up',               // health bawaan Laravel
        'health',           // health pasca-deploy
        'internal/cron',    // cron tervalidasi Bearer CRON_SECRET
        'api/v1/health',    // health API publik
        'api/v1/auth/login', // login API publik (throttle)
        'sanctum/csrf-cookie', // cookie CSRF Sanctum untuk API same-origin
        '_ignition',        // error handler lokal (tidak ada di produksi)
        '{fallbackPlaceholder}', // fallback 404 untuk path tak dikenal (bukan halaman terproteksi)
        'storage',          // penyajian aset storage lokal bawaan framework (bukan data privat)
    ];
}

function sweepUri(string $uri): string
{
    $dummy = (string) Str::uuid();

    $path = preg_replace('/\{[^}]+}/', $dummy, $uri);

    return '/'.ltrim((string) $path, '/');
}

it('menolak tamu pada semua route di luar allowlist publik', function () {
    $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);

    $allowed = sweepPublicPrefixes();
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        $isPublic = false;

        foreach ($allowed as $prefix) {
            $matches = $prefix === ''
                ? in_array($uri, ['', '/'], true)
                : ($uri === $prefix || str_starts_with($uri, $prefix.'/'));

            if ($matches) {
                $isPublic = true;

                break;
            }
        }

        if ($isPublic) {
            continue;
        }

        $method = collect($route->methods())->first(
            fn (string $m): bool => in_array($m, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
        );

        if ($method === null) {
            continue;
        }

        $response = $this->call($method, sweepUri($uri));
        $isApi = str_starts_with($uri, 'api/');

        $checked++;

        if ($isApi) {
            expect($response->getStatusCode())->toBe(401, "API {$method} {$uri} seharusnya 401 untuk tamu");
        } else {
            $status = $response->getStatusCode();
            expect(in_array($status, [301, 302], true))->toBeTrue("Web {$method} {$uri} seharusnya redirect, dapat {$status}");

            if ($status === 302) {
                expect($response->headers->get('Location'))->toContain('/login');
            }
        }
    }

    expect($checked)->toBeGreaterThan(120);
});

it('mengizinkan akses ke route allowlist publik yang memang dirancang publik', function () {
    $this->get('/')->assertOk();
    $this->get('/login')->assertOk();
    $this->get('/health')->assertOk();
    $this->get('/sanctum/csrf-cookie')->assertNoContent();
});
