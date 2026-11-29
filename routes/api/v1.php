<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\ChangePasswordController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Support\Facades\Route;

// Publik
Route::get('health', HealthController::class)->name('health');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

// Harus login (Sanctum: cookie session untuk Blade, token bila nanti dibutuhkan)
Route::middleware(['auth:sanctum', EnsurePasswordIsChanged::class])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('me', MeController::class)->name('me');
    Route::put('me/password', ChangePasswordController::class)->name('me.password');

    // Modul fase berikutnya didaftarkan di sini, contoh:
    // Route::apiResource('users', UserController::class);
});
