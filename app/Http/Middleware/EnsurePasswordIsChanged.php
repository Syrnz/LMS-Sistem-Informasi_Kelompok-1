<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akun buatan admin/impor wajib mengganti kata sandi sebelum memakai fitur lain. */
class EnsurePasswordIsChanged
{
    private const ALLOWED_ROUTES = [
        'password.change',
        'password.change.update',
        'logout',
        'api.v1.me',
        'api.v1.me.password',
        'api.v1.auth.logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs(self::ALLOWED_ROUTES)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Anda harus mengganti kata sandi terlebih dahulu.'], 403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
