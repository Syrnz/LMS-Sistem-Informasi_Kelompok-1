<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\OfferingLecturerRequest;
use App\Http\Resources\OfferingLecturerResource;
use App\Models\CourseOffering;
use App\Models\OfferingLecturer;
use App\Services\Academic\CourseOfferingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfferingLecturerController extends ApiController
{
    public function __construct(private readonly CourseOfferingService $offerings) {}

    public function store(OfferingLecturerRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $data = $request->validated();
        $assignment = $this->offerings->assignLecturer(
            $course_offering,
            $data['lecturer_id'],
            $data['teaching_role'],
            $request->user(),
        );

        return $this->created((new OfferingLecturerResource($assignment->load('lecturer')))->resolve());
    }

    public function update(
        OfferingLecturerRequest $request,
        CourseOffering $course_offering,
        OfferingLecturer $offering_lecturer,
    ): JsonResponse {
        $assignment = $this->offerings->updateLecturerRole(
            $course_offering,
            $offering_lecturer,
            $request->validated('teaching_role'),
            $request->user(),
        );

        return $this->data((new OfferingLecturerResource($assignment->load('lecturer')))->resolve());
    }

    public function destroy(Request $request, CourseOffering $course_offering, OfferingLecturer $offering_lecturer): JsonResponse
    {
        $this->offerings->removeLecturer($course_offering, $offering_lecturer, $request->user());

        return $this->noContent();
    }
}
