<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Discussions\StoreDiscussionReplyRequest;
use App\Http\Requests\Discussions\UpdateDiscussionReplyRequest;
use App\Http\Resources\DiscussionReplyResource;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Services\Learning\DiscussionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DiscussionReplyController extends ApiController
{
    public function __construct(private readonly DiscussionService $discussions) {}

    public function index(DiscussionThread $discussion, Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = $this->discussions->paginateReplies(
            $discussion,
            $filters,
            $request->user(),
            (int) ($filters['per_page'] ?? 30),
        );

        return $this->data(DiscussionReplyResource::collection($page)->resolve($request), meta: $this->meta($page));
    }

    public function store(StoreDiscussionReplyRequest $request, DiscussionThread $discussion): JsonResponse
    {
        $reply = $this->discussions->createReply($discussion, $request->validated(), $request->user());

        return $this->created((new DiscussionReplyResource($reply))->resolve($request));
    }

    public function update(UpdateDiscussionReplyRequest $request, DiscussionReply $reply): JsonResponse
    {
        $reply = $this->discussions->updateReply($reply, $request->validated(), $request->user());

        return $this->data((new DiscussionReplyResource($reply))->resolve($request));
    }

    public function destroy(DiscussionReply $reply, Request $request): JsonResponse
    {
        $this->discussions->deleteReply($reply, $request->user());

        return $this->noContent();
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
