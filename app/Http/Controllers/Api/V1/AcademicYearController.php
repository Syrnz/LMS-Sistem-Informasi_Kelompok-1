<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\AcademicYearRequest;
use App\Http\Resources\AcademicYearResource;
use App\Models\AcademicYear;
use App\Services\Academic\AcademicYearService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicYearController extends ApiController
{
    public function __construct(private readonly AcademicYearService $years) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = $this->years->paginate($filters, (int) ($filters['per_page'] ?? 15));

        return $this->data(AcademicYearResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(AcademicYear $academicYear): JsonResponse
    {
        return $this->data((new AcademicYearResource($academicYear->loadCount('semesters')))->resolve());
    }

    public function store(AcademicYearRequest $request): JsonResponse
    {
        $year = $this->years->create($request->validated(), $request->user());

        return $this->created((new AcademicYearResource($year->loadCount('semesters')))->resolve());
    }

    public function update(AcademicYearRequest $request, AcademicYear $academicYear): JsonResponse
    {
        $year = $this->years->update($academicYear, $request->validated(), $request->user());

        return $this->data((new AcademicYearResource($year->loadCount('semesters')))->resolve());
    }

    public function destroy(Request $request, AcademicYear $academicYear): JsonResponse
    {
        $this->years->delete($academicYear, $request->user());

        return $this->noContent();
    }

    public function activate(Request $request, AcademicYear $academicYear): JsonResponse
    {
        $year = $this->years->activate($academicYear, $request->user());

        return $this->data((new AcademicYearResource($year->loadCount('semesters')))->resolve());
    }
}
