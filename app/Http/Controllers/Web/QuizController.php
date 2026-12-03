<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\QuizQuestionRequest;
use App\Http\Requests\Learning\QuizRequest;
use App\Http\Requests\Learning\ReorderQuizQuestionsRequest;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuizController extends Controller
{
    public function __construct(
        private readonly QuizService $quizzes,
        private readonly QuizQuestionService $questions,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasAnyRole(['dosen', 'mahasiswa']), 403);
        $user = $request->user();
        $items = Quiz::query()
            ->whereHas('section.courseOffering', function ($offerings) use ($user) {
                if ($user->hasRole('mahasiswa') && $user->student) {
                    $offerings->whereHas('enrollments', fn ($enrollments) => $enrollments
                        ->where('student_id', $user->student->id)
                        ->where('status', 'active'));
                } elseif ($user->hasRole('dosen') && $user->lecturer) {
                    $offerings->whereHas('offeringLecturers', fn ($lecturers) => $lecturers
                        ->where('lecturer_id', $user->lecturer->id));
                } else {
                    $offerings->whereRaw('1 = 0');
                }
            })
            ->with(['section.courseOffering.course'])
            ->where(function ($query) use ($user) {
                if ($user->hasRole('dosen')) {
                    return;
                }
                $query->where('status', '!=', 'draft');
            })
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('quizzes.index', [
            'title' => 'Kuis',
            'items' => $items,
            'isStudent' => $user->hasRole('mahasiswa'),
        ]);
    }

    public function classIndex(Request $request, CourseOffering $course_offering): View
    {
        $this->authorizeView($request, $course_offering);

        return view('quizzes.class-index', [
            'title' => 'Kuis',
            'item' => $course_offering,
            'items' => $this->quizzes->list($course_offering, $request->user()),
            'isContentManager' => $request->user()->can('manageContent', $course_offering),
        ]);
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Kuis berhasil disimpan sebagai draf.');
    }

    public function update(QuizRequest $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->update($course_offering, $quiz, $request->validated(), $request->user());

        return back()->with('status', 'Perubahan kuis berhasil disimpan.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->delete($quiz, $request->user());

        return back()->with('status', 'Kuis berhasil dihapus.');
    }

    public function publish(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->publish($quiz, $request->user());

        return back()->with('status', 'Kuis berhasil diterbitkan.');
    }

    public function close(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->close($quiz, $request->user());

        return back()->with('status', 'Kuis berhasil ditutup.');
    }

    public function storeQuestion(QuizQuestionRequest $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->questions->create($quiz, $request->validated(), $request->user());

        return back()->with('status', 'Soal kuis berhasil ditambahkan.');
    }

    public function updateQuestion(QuizQuestionRequest $request, CourseOffering $course_offering, Quiz $quiz, QuizQuestion $quiz_question): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        abort_unless($quiz_question->quiz_id === $quiz->id, 404);
        $this->questions->update($quiz_question, $request->validated(), $request->user());

        return back()->with('status', 'Soal kuis berhasil diperbarui.');
    }

    public function destroyQuestion(Request $request, CourseOffering $course_offering, Quiz $quiz, QuizQuestion $quiz_question): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        abort_unless($quiz_question->quiz_id === $quiz->id, 404);
        $this->questions->delete($quiz_question, $request->user());

        return back()->with('status', 'Soal kuis berhasil dihapus.');
    }

    public function reorderQuestions(ReorderQuizQuestionsRequest $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->questions->reorder($quiz, $request->validated('ordered_ids'), $request->user());

        return back()->with('status', 'Urutan soal kuis berhasil disimpan.');
    }

    private function authorizeView(Request $request, CourseOffering $offering): void
    {
        abort_unless(
            $request->user()->can('viewContent', $offering)
                || $request->user()->can('manageContent', $offering),
            403,
        );
    }
}
