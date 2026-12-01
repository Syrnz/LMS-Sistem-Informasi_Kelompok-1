<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\StoreEnrollmentRequest;
use App\Http\Requests\Academic\UpdateEnrollmentRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Services\Academic\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EnrollmentController extends ApiController
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'dropped', 'completed'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $page = $this->enrollments->paginate(
            $course_offering,
            $filters,
            $request->user(),
            (int) ($filters['per_page'] ?? 20),
        );

        return $this->data(EnrollmentResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function store(StoreEnrollmentRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $enrollments = $this->enrollments->enrollStudents(
            $course_offering,
            $request->validated('student_ids'),
            $request->user(),
        );
        $enrollments->each(fn (Enrollment $enrollment) => $enrollment->load('student'));

        return $this->created(EnrollmentResource::collection($enrollments)->resolve());
    }

    public function update(
        UpdateEnrollmentRequest $request,
        CourseOffering $course_offering,
        Enrollment $enrollment,
    ): JsonResponse {
        $enrollment = $this->enrollments->updateStatus(
            $course_offering,
            $enrollment,
            $request->validated('status'),
            $request->user(),
        );

        return $this->data((new EnrollmentResource($enrollment->load('student')))->resolve());
    }

    public function destroy(Request $request, CourseOffering $course_offering, Enrollment $enrollment): JsonResponse
    {
        $this->enrollments->delete($course_offering, $enrollment, $request->user());

        return $this->noContent();
    }
}
