<?php

namespace App\Providers;

use App\Models\ClassSession;
use App\Services\AuditLogger;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(AuditLogger $audit): void
    {
        // Paksa HTTPS di production
        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting($audit);
    }

    private function configureRateLimiting(AuditLogger $audit): void
    {
        // Seluruh API: per user (atau per IP bila belum login)
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Login: per kombinasi email/NIM/NIDN + IP (cegah brute force)
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('login', $request->input('email'))).'|'.$request->ip()));

        // Reset kata sandi oleh Admin Prodi/Super Admin: per admin (atau IP)
        RateLimiter::for('password-reset-admin', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip())));

        // Upload file: lebih ketat
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        // Gambar publik landing page: 120 permintaan per menit per IP.
        RateLimiter::for('public-media', fn (Request $request) => Limit::perMinute(120)
            ->by($request->ip()));

        // Health check pasca-deploy.
        RateLimiter::for('health', fn (Request $request) => Limit::perMinute(60)
            ->by($request->ip()));

        // Cron internal: ketat karena memicu pekerjaan pemeliharaan.
        RateLimiter::for('internal-cron', fn (Request $request) => Limit::perMinute(6)
            ->by($request->ip()));

        // Pembuatan topik/balasan diskusi: 10 per menit per pengguna.
        RateLimiter::for('discussions', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip())));

        RateLimiter::for('attendance-checkin', function (Request $request) use ($audit) {
            $routeSession = $request->route('class_session');
            $sessionId = $routeSession instanceof ClassSession ? $routeSession->id : (string) $routeSession;
            $user = $request->user('sanctum') ?? $request->user();
            $userId = (string) ($user?->getAuthIdentifier() ?: $request->ip());
            $key = $userId.'|'.$sessionId;
            $attempts = max(1, (int) config('lms.attendance.checkin_attempts', 5));
            $decaySeconds = max(1, (int) config('lms.attendance.checkin_decay_seconds', 60));

            return Limit::perSecond($attempts, $decaySeconds)
                ->by($key)
                ->response(function (Request $request, array $headers) use ($audit, $key, $routeSession, $sessionId) {
                    $message = 'Terlalu banyak percobaan check-in. Coba kembali beberapa saat lagi.';

                    if (Cache::add('attendance-checkin-rate-limit-audit:'.hash('sha256', $key), true, 60)) {
                        $session = $routeSession instanceof ClassSession
                            ? $routeSession
                            : ClassSession::query()->find($sessionId);

                        if ($session !== null) {
                            $audit->log(
                                'attendance.checkin_rate_limited',
                                'academic',
                                $session,
                                null,
                                ['limit_reached' => true],
                                $request->user('sanctum')?->getAuthIdentifier() ?? $request->user()?->getAuthIdentifier(),
                            );
                        }
                    }

                    if ($request->expectsJson()) {
                        return response()->json(['message' => $message, 'errors' => []], 429, $headers);
                    }

                    return back()->withErrors(['code' => $message])->withInput()->setStatusCode(429);
                });
        });
    }
}
