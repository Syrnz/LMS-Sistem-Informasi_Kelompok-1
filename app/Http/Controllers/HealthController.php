<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pemeriksaan kesehatan pasca-deploy. Tanpa rahasia, tanpa nama host.
 * Status 200 bila database dan tabel cache/sessions dapat dibaca, 503 bila tidak.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->probe(fn () => DB::select('select 1 as ok')),
            'cache' => $this->probe(fn () => DB::table('cache')->limit(1)->count()),
            'sessions' => $this->probe(fn () => DB::table('sessions')->limit(1)->count()),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'unavailable',
            'checks' => $checks,
            'version' => config('app.version'),
            'commit' => config('app.commit'),
        ], $healthy ? 200 : 503);
    }

    private function probe(callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
