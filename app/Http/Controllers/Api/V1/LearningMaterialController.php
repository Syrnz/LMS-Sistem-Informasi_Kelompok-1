<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\LearningMaterialRequest;
use App\Http\Resources\LearningMaterialResource;
use App\Models\CourseOffering;
use App\Models\LearningMaterial;
use App\Models\MediaFile;
use App\Services\Learning\LearningMaterialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LearningMaterialController extends ApiController
{
    public function __construct(private readonly LearningMaterialService $materials) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        Gate::authorize('viewContent', $course_offering);

        return $this->data(LearningMaterialResource::collection(
            $this->materials->list($course_offering, $request->user()),
        )->resolve());
    }

    public function store(LearningMaterialRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $material = $this->materials->create($course_offering, $request->validated(), $request->user());

        return $this->created((new LearningMaterialResource($material))->resolve());
    }

    public function show(CourseOffering $course_offering, LearningMaterial $material, Request $request): JsonResponse
    {
        Gate::authorize('viewContent', $course_offering);
        $material = $this->materials->find($course_offering, $material);

        abort_if(
            ! $request->user()->can('viewDraftContent', $course_offering)
                && ($material->status !== 'published' || ! $material->section->is_published),
            404,
        );

        return $this->data((new LearningMaterialResource($material))->resolve());
    }

    public function update(
        LearningMaterialRequest $request,
        CourseOffering $course_offering,
        LearningMaterial $material,
    ): JsonResponse {
        $material = $this->materials->update($course_offering, $material, $request->validated(), $request->user());

        return $this->data((new LearningMaterialResource($material))->resolve());
    }

    public function destroy(Request $request, CourseOffering $course_offering, LearningMaterial $material): JsonResponse
    {
        Gate::authorize('manageContent', $course_offering);
        $material = $this->materials->find($course_offering, $material);
        $this->materials->delete($material, $request->user());

        return $this->noContent();
    }

    public function publish(Request $request, CourseOffering $course_offering, LearningMaterial $material): JsonResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'published');
    }

    public function unpublish(Request $request, CourseOffering $course_offering, LearningMaterial $material): JsonResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'draft');
    }

    public function archive(Request $request, CourseOffering $course_offering, LearningMaterial $material): JsonResponse
    {
        return $this->changeStatus($request, $course_offering, $material, 'archived');
    }

    public function destroyAttachment(
        Request $request,
        CourseOffering $course_offering,
        LearningMaterial $material,
        MediaFile $media_file,
    ): JsonResponse {
        Gate::authorize('manageContent', $course_offering);
        $material = $this->materials->find($course_offering, $material);
        $this->materials->removeAttachment($material, $media_file, $request->user());

        return $this->noContent();
    }

    private function changeStatus(
        Request $request,
        CourseOffering $offering,
        LearningMaterial $material,
        string $status,
    ): JsonResponse {
        Gate::authorize('manageContent', $offering);
        $material = $this->materials->find($offering, $material);
        $updated = match ($status) {
            'published' => $this->materials->publish($material, $request->user()),
            'draft' => $this->materials->unpublish($material, $request->user()),
            default => $this->materials->archive($material, $request->user()),
        };

        return $this->data((new LearningMaterialResource($updated))->resolve());
    }
}
