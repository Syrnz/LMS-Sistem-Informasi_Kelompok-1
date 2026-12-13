<?php

namespace App\Http\Controllers;

use App\Services\Operations\HousekeepingService;
use Illuminate\Http\JsonResponse;

/** Endpoint cron harian (Vercel Cron). Autentikasi Bearer CRON_SECRET ada di middleware. */
class InternalCronController extends Controller
{
    public function housekeeping(HousekeepingService $housekeeping): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'ran_at' => now('UTC')->toIso8601String(),
            'summary' => $housekeeping->run(),
        ]);
    }
}
