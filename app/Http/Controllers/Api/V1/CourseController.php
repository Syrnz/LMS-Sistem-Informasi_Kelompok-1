<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Academic\CourseRequest;
use App\Http\Resources\CourseResource;
use App\Models\Course;
use App\Services\Academic\CourseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends ApiController
{
    public function __construct(private readonly CourseService $courses) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'study_program_id' => ['nullable', 'uuid', 'exists:study_programs,id'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $page = $this->courses->paginate($filters, $request->user(), (int) ($filters['per_page'] ?? 15));

        return $this->data(CourseResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function show(Course $course, Request $request): JsonResponse
    {
        $this->courses->ensureAccess($course, $request->user());

        return $this->data((new CourseResource($course->load('studyProgram')))->resolve());
    }

    public function store(CourseRequest $request): JsonResponse
    {
        $course = $this->courses->create($request->validated(), $request->user());

        return $this->created((new CourseResource($course->load('studyProgram')))->resolve());
    }

    public function update(CourseRequest $request, Course $course): JsonResponse
    {
        $course = $this->courses->update($course, $request->validated(), $request->user());

        return $this->data((new CourseResource($course->load('studyProgram')))->resolve());
    }

    public function destroy(Course $course, Request $request): JsonResponse
    {
        $this->courses->delete($course, $request->user());

        return $this->noContent();
    }
}
