<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\GradeScaleRequest;
use App\Http\Resources\GradeScaleEntryResource;
use App\Services\Learning\GradeScaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GradeScaleController extends ApiController
{
    public function __construct(private readonly GradeScaleService $scale) {}

    public function index(Request $request): JsonResponse
    {
        return $this->data(GradeScaleEntryResource::collection($this->scale->entries())->resolve($request));
    }

    public function update(GradeScaleRequest $request): JsonResponse
    {
        $entries = $this->scale->update($request->validated()['entries'], $request->user());

        return $this->data(GradeScaleEntryResource::collection($entries)->resolve($request));
    }
}
