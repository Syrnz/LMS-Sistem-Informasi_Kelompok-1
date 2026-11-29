<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

// Publik
Route::get('health', HealthController::class)->name('health');

// Harus login (Sanctum: cookie session untuk Blade, token bila nanti dibutuhkan)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', MeController::class)->name('me');

    // Modul fase berikutnya didaftarkan di sini, contoh:
    // Route::apiResource('course-offerings', CourseOfferingController::class);
});
