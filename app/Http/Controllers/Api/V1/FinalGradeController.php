<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Learning\FinalGradePublishRequest;
use App\Http\Requests\Learning\FinalGradeUnpublishRequest;
use App\Http\Resources\FinalGradeOverviewResource;
use App\Http\Resources\StudentFinalGradeListResource;
use App\Http\Resources\StudentFinalGradeResource;
use App\Models\CourseOffering;
use App\Services\Learning\FinalGradeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinalGradeController extends ApiController
{
    public function __construct(private readonly FinalGradeService $finalGrades) {}

    public function overview(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $overview = $this->finalGrades->overview($course_offering, $request->user());

        return $this->data((new FinalGradeOverviewResource($overview))->resolve($request));
    }

    public function publish(FinalGradePublishRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $result = $this->finalGrades->publish(
            $course_offering,
            (bool) ($request->validated()['confirm_incomplete'] ?? false),
            $request->user(),
        );

        return $this->data($result);
    }

    public function unpublish(FinalGradeUnpublishRequest $request, CourseOffering $course_offering): JsonResponse
    {
        $result = $this->finalGrades->unpublish(
            $course_offering,
            (string) $request->validated()['reason'],
            $request->user(),
        );

        return $this->data($result);
    }

    public function mine(Request $request): JsonResponse
    {
        $list = $this->finalGrades->listForStudent($request->user());

        return $this->data((new StudentFinalGradeListResource($list))->resolve($request));
    }

    public function showMine(CourseOffering $course_offering, Request $request): JsonResponse
    {
        $result = $this->finalGrades->forStudentInOffering($course_offering, $request->user());

        abort_unless($result['published'], 404, 'Nilai akhir belum dipublikasikan.');

        return $this->data((new StudentFinalGradeResource($result))->resolve($request));
    }
}
