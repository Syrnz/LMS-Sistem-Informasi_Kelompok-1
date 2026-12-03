<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\ClassSessionRequest;
use App\Http\Requests\Academic\GenerateClassSessionsRequest;
use App\Http\Requests\Academic\UpdateClassSessionStatusRequest;
use App\Http\Resources\ClassSessionResource;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\ClassSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassSessionController extends ApiController
{
    public function __construct(private readonly ClassSessionService $sessions) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        Gate::authorize('viewSessions', $course_offering);
        $this->setCodeVisibility($course_offering, $request);

        return $this->data(ClassSessionResource::collection(
            $this->sessions->list($course_offering, $request->user()),
        )->resolve());
    }

    public function store(ClassSessionRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $session = $this->sessions->create($course_offering, $request->validated(), $request->user());
        $this->setCodeVisibility($course_offering, $request);

        return $this->created((new ClassSessionResource($session))->resolve());
    }

    public function generate(GenerateClassSessionsRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $result = $this->sessions->generateFromSchedules($course_offering, $request->validated(), $request->user());
        $this->setCodeVisibility($course_offering, $request);

        return $this->created(
            ClassSessionResource::collection($result['sessions'])->resolve(),
            [
                'created_count' => $result['created_count'],
                'skipped_count' => $result['skipped_count'],
            ],
        );
    }

    public function show(
        CourseOffering $course_offering,
        ClassSession $class_session,
        Request $request,
    ): JsonResponse {
        Gate::authorize('viewSessions', $course_offering);
        $session = $this->sessions->find($course_offering, $class_session, $request->user());
        $this->setCodeVisibility($course_offering, $request);

        return $this->data((new ClassSessionResource($session))->resolve());
    }

    public function update(
        ClassSessionRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): JsonResponse {
        $session = $this->sessions->update($course_offering, $class_session, $request->validated(), $request->user());
        $this->setCodeVisibility($course_offering, $request);

        return $this->data((new ClassSessionResource($session))->resolve());
    }

    public function destroy(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): JsonResponse {
        Gate::authorize('manageSessions', $course_offering);
        $this->sessions->delete($course_offering, $class_session, $request->user());

        return $this->noContent();
    }

    public function status(
        UpdateClassSessionStatusRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): JsonResponse {
        $session = $this->sessions->changeStatus(
            $course_offering,
            $class_session,
            $request->validated('status'),
            $request->user(),
        );
        $this->setCodeVisibility($course_offering, $request);

        return $this->data((new ClassSessionResource($session))->resolve());
    }

    private function setCodeVisibility(CourseOffering $offering, Request $request): void
    {
        $offering->loadMissing('offeringLecturers');
        $request->attributes->set(
            'can_manage_session_attendance_code',
            $request->user()->can('manageSessions', $offering),
        );
    }
}
