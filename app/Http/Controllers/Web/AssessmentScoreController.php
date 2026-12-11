<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\AssessmentScoreRequest;
use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use App\Services\Learning\GradebookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentScoreController extends Controller
{
    public function __construct(private readonly GradebookService $gradebook) {}

    public function edit(Request $request, CourseOffering $course_offering, AssessmentItem $assessment_item): View
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);

        $sheet = $this->gradebook->scoreSheet($course_offering, $assessment_item, $request->user());
        $course_offering->loadMissing(['course', 'semester.academicYear']);

        return view('assessment.scores', [
            'title' => 'Isi Nilai Komponen',
            'item' => $course_offering,
            'sheet' => $sheet,
            'canManage' => Gate::forUser($request->user())->allows('manageGrading', $course_offering),
        ]);
    }

    public function update(AssessmentScoreRequest $request, CourseOffering $course_offering, AssessmentItem $assessment_item): RedirectResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);

        $result = $this->gradebook->saveManualScores(
            $course_offering,
            $assessment_item,
            $request->validated()['scores'],
            $request->user(),
        );

        return back()->with('status', "{$result['saved']} nilai disimpan, {$result['cleared']} nilai dihapus.");
    }
}
