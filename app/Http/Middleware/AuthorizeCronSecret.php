<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melindungi endpoint cron internal. Tanpa CRON_SECRET, endpoint dianggap tidak ada (404).
 * Token salah selalu 401 tanpa detail.
 */
class AuthorizeCronSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('security.cron.secret', '');

        if ($secret === '') {
            abort(404);
        }

        $header = (string) $request->header('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';

        if ($token === '' || ! hash_equals($secret, $token)) {
            return response()->json(['message' => 'Tidak diizinkan.'], 401);
        }

        return $next($request);
    }
}
