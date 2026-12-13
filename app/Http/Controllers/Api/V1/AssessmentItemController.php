<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\AssessmentItemRequest;
use App\Http\Resources\AssessmentItemResource;
use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use App\Services\Learning\AssessmentItemService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentItemController extends ApiController
{
    public function __construct(private readonly AssessmentItemService $items) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $result = $this->items->listForOffering($course_offering, $request->user());

        return $this->data(
            AssessmentItemResource::collection($result['items'])->resolve($request),
            meta: $result['summary'],
        );
    }

    public function sources(CourseOffering $course_offering, Request $request): JsonResponse
    {
        return $this->data($this->items->linkableSources($course_offering, $request->user()));
    }

    public function store(AssessmentItemRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $item = $this->items->create($course_offering, $request->validated(), $request->user());

        return $this->created((new AssessmentItemResource($item))->resolve($request));
    }

    public function update(AssessmentItemRequest $request, CourseOffering $course_offering, AssessmentItem $assessment_item): JsonResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);
        $item = $this->items->update($assessment_item, $request->validated(), $request->user());

        return $this->data((new AssessmentItemResource($item))->resolve($request));
    }

    public function destroy(Request $request, CourseOffering $course_offering, AssessmentItem $assessment_item): JsonResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);
        $this->items->delete($assessment_item, $request->user());

        return $this->noContent();
    }
}
