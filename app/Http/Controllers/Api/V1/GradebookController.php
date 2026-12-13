<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\AssessmentScoreRequest;
use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use App\Services\Learning\GradebookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GradebookController extends ApiController
{
    public function __construct(private readonly GradebookService $gradebook) {}

    public function index(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $book = $this->gradebook->forOffering($course_offering, $request->user());

        return $this->data(
            ['items' => $book['items'], 'rows' => $book['rows']],
            meta: $book['summary'],
        );
    }

    public function updateScores(AssessmentScoreRequest $request, CourseOffering $course_offering, AssessmentItem $assessment_item): JsonResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);

        return $this->data($this->gradebook->saveManualScores(
            $course_offering,
            $assessment_item,
            $request->validated()['scores'],
            $request->user(),
        ));
    }
}
