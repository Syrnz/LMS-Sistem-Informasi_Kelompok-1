<?php

use Illuminate\Support\Facades\Route;

// Laravel otomatis memberi prefix "/api" pada file ini.
Route::prefix('v1')->name('api.v1.')->group(base_path('routes/api/v1.php'));
