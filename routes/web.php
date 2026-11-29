<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// SEMENTARA sampai modul Auth (Fase 2) dan landing page (Fase 8) dikerjakan.
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login', ['title' => 'Masuk'])->name('login');

    Route::post('/login', function (Request $request) {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // SEMENTARA: nanti tambahkan syarat is_active = true saat kolomnya ada.
        if (Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended('/dashboard');
        }

        return back()->withErrors(['email' => 'Email atau kata sandi salah.'])->onlyInput('email');
    })->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::view('/dashboard', 'dashboard.index', ['title' => 'Dashboard'])->name('dashboard');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

// Fallback: URL /api/* yang tidak dikenal harus tetap JSON, bukan halaman HTML.
Route::fallback(function (Request $request) {
    if ($request->is('api/*')) {
        throw new NotFoundHttpException;
    }

    return response()->view('errors.404-page', [], 404);
});
