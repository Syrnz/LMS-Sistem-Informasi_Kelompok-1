<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\SubmissionRequest;
use App\Http\Resources\AssignmentResource;
use App\Http\Resources\AssignmentSubmissionResource;
use App\Http\Resources\SubmissionAttemptResource;
use App\Models\Assignment;
use App\Services\Learning\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubmissionController extends ApiController
{
    public function __construct(private readonly SubmissionService $submissions) {}

    public function show(Assignment $assignment, Request $request): JsonResponse
    {
        $detail = $this->submissions->detailForStudent($assignment, $request->user());
        $submission = $detail['submission'];

        return $this->data([
            'assignment' => (new AssignmentResource($detail['assignment']))->resolve($request),
            'submission' => $submission === null
                ? null
                : (new AssignmentSubmissionResource($submission))->resolve($request),
            'max_attempts' => $detail['assignment']->max_attempts,
            'attempts_used' => $detail['attempts_used'],
            'attempts_remaining' => $detail['attempts_remaining'],
            'can_submit' => $detail['can_submit'],
        ]);
    }

    public function store(SubmissionRequest $request, Assignment $assignment): JsonResponse
    {
        $attempt = $this->submissions->submit($assignment, $request->validated(), $request->user());

        return $this->data(
            (new SubmissionAttemptResource($attempt))->resolve($request),
            $attempt->wasRecentlyCreated ? 201 : 200,
        );
    }
}
