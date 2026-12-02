<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\CourseSectionRequest;
use App\Http\Requests\Learning\ReorderCourseSectionsRequest;
use App\Http\Resources\CourseSectionResource;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Services\Learning\CourseSectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CourseSectionController extends ApiController
{
    public function __construct(private readonly CourseSectionService $sections) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        Gate::authorize('viewContent', $course_offering);

        return $this->data(CourseSectionResource::collection(
            $this->sections->list($course_offering, $request->user()),
        )->resolve());
    }

    public function store(CourseSectionRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $section = $this->sections->create($course_offering, $request->validated(), $request->user());

        return $this->created((new CourseSectionResource($section->load('materials.attachments.mediaFile')))->resolve());
    }

    public function update(
        CourseSectionRequest $request,
        CourseOffering $course_offering,
        CourseSection $section,
    ): JsonResponse {
        $section = $this->sections->update($course_offering, $section, $request->validated(), $request->user());

        return $this->data((new CourseSectionResource($section->load('materials.attachments.mediaFile')))->resolve());
    }

    public function destroy(Request $request, CourseOffering $course_offering, CourseSection $section): JsonResponse
    {
        Gate::authorize('manageContent', $course_offering);
        $this->sections->delete($course_offering, $section, $request->user());

        return $this->noContent();
    }

    public function reorder(ReorderCourseSectionsRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $this->sections->reorder($course_offering, $request->validated('ordered_ids'), $request->user());

        return $this->data(CourseSectionResource::collection(
            $this->sections->list($course_offering, $request->user()),
        )->resolve());
    }
}
