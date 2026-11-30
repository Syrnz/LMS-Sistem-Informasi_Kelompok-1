<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\StudyProgram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Daftar prodi untuk dropdown formulir. CRUD prodi lengkap dikerjakan di Fase 3. */
class StudyProgramLookupController extends ApiController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $programs = StudyProgram::query()
            ->where('is_active', true)
            ->when(! $user->hasRole('super_admin'), fn ($q) => $q->whereIn('id', $user->managedStudyProgramIds()))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return $this->data($programs->map->only(['id', 'code', 'name'])->values());
    }
}
