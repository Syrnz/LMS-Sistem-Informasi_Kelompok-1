<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\CourseOfferingRequest;
use App\Http\Resources\CourseOfferingResource;
use App\Models\CourseOffering;
use App\Services\Academic\CourseOfferingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourseOfferingController extends ApiController
{
    public function __construct(private readonly CourseOfferingService $offerings) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'course_id' => ['nullable', 'uuid', 'exists:courses,id'],
            'semester_id' => ['nullable', 'uuid', 'exists:semesters,id'],
            'status' => ['nullable', Rule::in(['draft', 'active', 'completed', 'cancelled'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $page = $this->offerings->paginate($filters, $request->user(), (int) ($filters['per_page'] ?? 15));

        return $this->data(CourseOfferingResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $this->offerings->ensureAccess($course_offering, $request->user());

        return $this->data((new CourseOfferingResource($course_offering->load([
            'course.studyProgram',
            'semester.academicYear',
            'offeringLecturers.lecturer',
        ])->loadCount(['offeringLecturers', 'enrollments'])))->resolve());
    }

    public function store(CourseOfferingRequest $request): JsonResponse
    {
        $offering = $this->offerings->create($request->validated(), $request->user());

        return $this->created((new CourseOfferingResource($offering->load(['course', 'semester.academicYear'])))->resolve());
    }

    public function update(CourseOfferingRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $offering = $this->offerings->update($course_offering, $request->validated(), $request->user());

        return $this->data((new CourseOfferingResource($offering->load(['course', 'semester.academicYear'])))->resolve());
    }

    public function destroy(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $this->offerings->delete($course_offering, $request->user());

        return $this->noContent();
    }
}
