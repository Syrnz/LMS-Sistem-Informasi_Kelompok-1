<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\AssessmentItemRequest;
use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use App\Services\Learning\AssessmentItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AssessmentItemController extends Controller
{
    private const CATEGORY_LABELS = [
        'assignment' => 'Tugas',
        'quiz' => 'Kuis',
        'midterm' => 'UTS',
        'final' => 'UAS',
        'participation' => 'Partisipasi',
        'project' => 'Proyek',
        'other' => 'Lainnya',
    ];

    public function __construct(private readonly AssessmentItemService $items) {}

    public function index(Request $request, CourseOffering $course_offering): View
    {
        $result = $this->items->listForOffering($course_offering, $request->user());
        $canManage = Gate::forUser($request->user())->allows('manageGrading', $course_offering);
        $course_offering->loadMissing(['course', 'semester.academicYear']);

        return view('assessment.items', [
            'title' => 'Komponen Penilaian',
            'item' => $course_offering,
            'items' => $result['items'],
            'summary' => $result['summary'],
            'canManage' => $canManage,
            'sources' => $canManage && ! $result['summary']['is_locked']
                ? $this->items->linkableSources($course_offering, $request->user())
                : ['assignments' => [], 'quizzes' => []],
            'categoryLabels' => self::CATEGORY_LABELS,
        ]);
    }

    public function store(AssessmentItemRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->items->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Komponen penilaian berhasil ditambahkan.');
    }

    public function update(AssessmentItemRequest $request, CourseOffering $course_offering, AssessmentItem $assessment_item): RedirectResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);
        $this->items->update($assessment_item, $request->validated(), $request->user());

        return back()->with('status', 'Komponen penilaian berhasil diperbarui.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, AssessmentItem $assessment_item): RedirectResponse
    {
        abort_unless($assessment_item->course_offering_id === $course_offering->id, 404);
        $this->items->delete($assessment_item, $request->user());

        return back()->with('status', 'Komponen penilaian berhasil dihapus.');
    }
}
