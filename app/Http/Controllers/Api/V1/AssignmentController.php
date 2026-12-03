<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\AssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\CourseOffering;
use App\Services\Learning\AssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssignmentController extends ApiController
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $page = $this->assignments->paginateForOffering(
            $course_offering,
            $request->validate(['per_page' => ['nullable', 'integer', 'between:1,100'], 'page' => ['nullable', 'integer', 'min:1']]),
            $request->user(),
            (int) $request->input('per_page', 20),
        );

        return $this->data(AssignmentResource::collection($page)->resolve($request), meta: [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function myClassIndex(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->assignments->paginateForOffering(
            $course_offering,
            $filters,
            $request->user(),
            (int) ($filters['per_page'] ?? 20),
        );

        return $this->data(AssignmentResource::collection($page)->resolve($request), meta: [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function store(AssignmentRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $assignment = $this->assignments->create($course_offering, $request->validated(), $request->user());

        return $this->created((new AssignmentResource($assignment))->resolve($request));
    }

    public function show(Assignment $assignment, Request $request): JsonResponse
    {
        $assignment = $this->assignments->findForViewer($assignment, $request->user());

        return $this->data((new AssignmentResource($assignment))->resolve($request));
    }

    public function update(AssignmentRequest $request, Assignment $assignment): JsonResponse
    {
        $assignment = $this->assignments->update($assignment, $request->validated(), $request->user());

        return $this->data((new AssignmentResource($assignment))->resolve($request));
    }

    public function destroy(Assignment $assignment, Request $request): JsonResponse
    {
        $assignment = $this->assignments->delete($assignment, $request->user());

        return $assignment === null
            ? $this->noContent()
            : $this->data((new AssignmentResource($assignment))->resolve($request));
    }

    public function publish(Assignment $assignment, Request $request): JsonResponse
    {
        $assignment = $this->assignments->publish($assignment, $request->user());

        return $this->data((new AssignmentResource($assignment))->resolve($request));
    }

    public function unpublish(Assignment $assignment, Request $request): JsonResponse
    {
        $assignment = $this->assignments->unpublish($assignment, $request->user());

        return $this->data((new AssignmentResource($assignment))->resolve($request));
    }
}
