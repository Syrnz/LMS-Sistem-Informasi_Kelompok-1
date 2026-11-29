<?php

use App\Http\Controllers\Web\Auth\ChangePasswordController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// SEMENTARA sampai landing page (Fase 8) dikerjakan.
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:password-reset')->name('password.update');
});

Route::middleware(['auth', EnsurePasswordIsChanged::class])->group(function () {
    Route::view('/dashboard', 'dashboard.index', ['title' => 'Dashboard'])->name('dashboard');

    Route::get('/password/change', [ChangePasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [ChangePasswordController::class, 'update'])->name('password.change.update');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

// Fallback: URL /api/* yang tidak dikenal harus tetap JSON, bukan halaman HTML.
Route::fallback(function (Request $request) {
    if ($request->is('api/*')) {
        throw new NotFoundHttpException;
    }

    return response()->view('errors.404-page', [], 404);
});
