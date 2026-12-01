<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\OfferingScheduleRequest;
use App\Http\Resources\OfferingScheduleResource;
use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Services\Academic\OfferingScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfferingScheduleController extends ApiController
{
    public function __construct(private readonly OfferingScheduleService $schedules) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        return $this->data(OfferingScheduleResource::collection(
            $this->schedules->list($course_offering, $request->user()),
        )->resolve());
    }

    public function store(OfferingScheduleRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $schedule = $this->schedules->create($course_offering, $request->validated(), $request->user());

        return $this->created((new OfferingScheduleResource($schedule))->resolve());
    }

    public function update(
        OfferingScheduleRequest $request,
        CourseOffering $course_offering,
        OfferingSchedule $offering_schedule,
    ): JsonResponse {
        $schedule = $this->schedules->update($course_offering, $offering_schedule, $request->validated(), $request->user());

        return $this->data((new OfferingScheduleResource($schedule))->resolve());
    }

    public function destroy(Request $request, CourseOffering $course_offering, OfferingSchedule $offering_schedule): JsonResponse
    {
        $this->schedules->delete($course_offering, $offering_schedule, $request->user());

        return $this->noContent();
    }
}
