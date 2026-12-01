<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\SemesterRequest;
use App\Http\Resources\SemesterResource;
use App\Models\Semester;
use App\Services\Academic\SemesterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SemesterController extends ApiController
{
    public function __construct(private readonly SemesterService $semesters) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'academic_year_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = $this->semesters->paginate($filters, (int) ($filters['per_page'] ?? 15));

        return $this->data(SemesterResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(Semester $semester): JsonResponse
    {
        return $this->data((new SemesterResource($semester->load('academicYear')))->resolve());
    }

    public function store(SemesterRequest $request): JsonResponse
    {
        $semester = $this->semesters->create($request->validated(), $request->user());

        return $this->created((new SemesterResource($semester->load('academicYear')))->resolve());
    }

    public function update(SemesterRequest $request, Semester $semester): JsonResponse
    {
        $semester = $this->semesters->update($semester, $request->validated(), $request->user());

        return $this->data((new SemesterResource($semester->load('academicYear')))->resolve());
    }

    public function destroy(Request $request, Semester $semester): JsonResponse
    {
        $this->semesters->delete($semester, $request->user());

        return $this->noContent();
    }

    public function activate(Request $request, Semester $semester): JsonResponse
    {
        $semester = $this->semesters->activate($semester, $request->user());

        return $this->data((new SemesterResource($semester->load('academicYear')))->resolve());
    }
}
