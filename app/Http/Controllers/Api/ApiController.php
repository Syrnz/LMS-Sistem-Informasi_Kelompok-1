<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Basis semua controller API. Menjaga format respons tetap seragam:
 *   sukses : { "data": ..., "meta": {} }
 *   gagal  : { "message": "...", "errors": {} }  (ditangani bootstrap/app.php)
 */
abstract class ApiController extends Controller
{
    protected function data(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => (object) $meta], $status);
    }

    protected function created(mixed $data, array $meta = []): JsonResponse
    {
        return $this->data($data, 201, $meta);
    }

    protected function noContent(): JsonResponse
    {
        return response()->json(null, 204);
    }
}
