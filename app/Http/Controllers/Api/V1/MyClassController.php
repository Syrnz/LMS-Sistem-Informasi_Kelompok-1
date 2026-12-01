<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\CourseOfferingResource;
use App\Models\CourseOffering;
use App\Services\Academic\MyClassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MyClassController extends ApiController
{
    public function __construct(private readonly MyClassService $classes) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'semester' => ['nullable', Rule::in(['active', 'all'])],
            'q' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $filters['semester'] ??= 'active';
        $page = $this->classes->paginate($request->user(), $filters, (int) ($filters['per_page'] ?? 15));

        return $this->data(CourseOfferingResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(CourseOffering $course_offering, Request $request): JsonResponse
    {
        Gate::authorize('viewMyClass', $course_offering);
        $offering = $this->classes->detail($course_offering, $request->user());

        return $this->data((new CourseOfferingResource($offering))->resolve());
    }
}
