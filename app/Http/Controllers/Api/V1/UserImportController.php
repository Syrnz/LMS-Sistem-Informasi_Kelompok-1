<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Users\ImportUsersRequest;
use App\Services\Users\UserImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/** POST /api/v1/users/import (multipart: type = mahasiswa|dosen, file = .csv). */
class UserImportController extends ApiController
{
    public function __construct(private readonly UserImportService $imports) {}

    public function store(ImportUsersRequest $request): JsonResponse
    {
        set_time_limit(300); // hash bcrypt per akun cukup lambat

        $result = $this->imports->import($request->input('type'), $request->file('file'), $request->user());

        return $this->data([
            'type' => $result['type'],
            'total' => $result['total'],
            'created_count' => count($result['created']),
            'failed_count' => count($result['failed']),
            'failed' => $result['failed'],
        ], meta: [
            // Kata sandi sementara: hanya ada di respons ini, tidak disimpan di server.
            'credentials' => array_map(
                fn (array $c) => Arr::only($c, ['line', 'identifier', 'name', 'email', 'password']),
                $result['created'],
            ),
        ]);
    }
}
