<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\StudyProgramRequest;
use App\Http\Resources\StudyProgramResource;
use App\Models\StudyProgram;
use App\Services\Academic\StudyProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CRUD prodi (Super Admin). Daftar prodi untuk dropdown tetap di GET /study-programs
 * (StudyProgramLookupController), sehingga resource ini tanpa index.
 */
class StudyProgramController extends ApiController
{
    public function __construct(private readonly StudyProgramService $programs) {}

    public function show(StudyProgram $studyProgram): JsonResponse
    {
        return $this->data((new StudyProgramResource($studyProgram->loadCount(['students', 'lecturers'])))->resolve());
    }

    public function store(StudyProgramRequest $request): JsonResponse
    {
        $program = $this->programs->create($request->validated(), $request->user());

        return $this->created((new StudyProgramResource($program))->resolve());
    }

    public function update(StudyProgramRequest $request, StudyProgram $studyProgram): JsonResponse
    {
        $program = $this->programs->update($studyProgram, $request->validated(), $request->user());

        return $this->data((new StudyProgramResource($program))->resolve());
    }

    public function destroy(Request $request, StudyProgram $studyProgram): JsonResponse
    {
        $this->programs->delete($studyProgram, $request->user());

        return $this->noContent();
    }
}
