<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Discussions\StoreDiscussionThreadRequest;
use App\Http\Requests\Discussions\UpdateDiscussionThreadRequest;
use App\Http\Resources\DiscussionThreadResource;
use App\Models\CourseOffering;
use App\Models\DiscussionThread;
use App\Services\Learning\DiscussionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscussionController extends ApiController
{
    public function __construct(private readonly DiscussionService $discussions) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = $this->discussions->paginateThreads(
            $course_offering,
            $filters,
            $request->user(),
            (int) ($filters['per_page'] ?? 20),
        );

        return $this->data(DiscussionThreadResource::collection($page)->resolve($request), meta: $this->meta($page));
    }

    public function store(StoreDiscussionThreadRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $thread = $this->discussions->createThread($course_offering, $request->validated(), $request->user());

        return $this->created((new DiscussionThreadResource($thread))->resolve($request));
    }

    public function show(DiscussionThread $discussion, Request $request): JsonResponse
    {
        $offering = $discussion->courseOffering;
        abort_if($offering === null, 404);

        $thread = $this->discussions->findThread($offering, $discussion, $request->user());

        return $this->data((new DiscussionThreadResource($thread))->resolve($request));
    }

    public function update(UpdateDiscussionThreadRequest $request, DiscussionThread $discussion): JsonResponse
    {
        $thread = $this->discussions->updateThread($discussion, $request->validated(), $request->user());

        return $this->data((new DiscussionThreadResource($thread))->resolve($request));
    }

    public function destroy(DiscussionThread $discussion, Request $request): JsonResponse
    {
        $this->discussions->deleteThread($discussion, $request->user());

        return $this->noContent();
    }

    public function close(DiscussionThread $discussion, Request $request): JsonResponse
    {
        $thread = $this->discussions->closeThread($discussion, $request->user());

        return $this->data((new DiscussionThreadResource($thread))->resolve($request));
    }

    public function reopen(DiscussionThread $discussion, Request $request): JsonResponse
    {
        $thread = $this->discussions->reopenThread($discussion, $request->user());

        return $this->data((new DiscussionThreadResource($thread))->resolve($request));
    }

    /** @return array<string, int> */
    private function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
