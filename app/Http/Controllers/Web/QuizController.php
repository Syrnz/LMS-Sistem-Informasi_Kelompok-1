<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\QuizAnswerRequest;
use App\Http\Requests\Learning\QuizQuestionRequest;
use App\Http\Requests\Learning\QuizRequest;
use App\Http\Requests\Learning\ReorderQuizQuestionsRequest;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizAttemptService;
use App\Services\Learning\QuizGradingService;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizReportService;
use App\Services\Learning\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuizController extends Controller
{
    public function __construct(
        private readonly QuizService $quizzes,
        private readonly QuizQuestionService $questions,
        private readonly QuizAttemptService $attempts,
        private readonly QuizGradingService $grading,
        private readonly QuizReportService $reports,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if ($user->hasRole('mahasiswa')) {
            $studentId = $user->student?->id;
            $quizzes = Quiz::query()
                ->where('status', 'published')
                ->whereHas('section.courseOffering.enrollments', fn ($q) => $q
                    ->where('student_id', $studentId)
                    ->where('status', 'active'))
                ->with(['section.courseOffering'])
                ->orderBy('close_at')
                ->get();

            return view('quizzes.student-index', ['title' => 'Kuis', 'quizzes' => $quizzes]);
        }

        $offerings = $this->quizzes->availableOfferings($user);
        $offeringIds = $offerings->modelKeys();
        $pendingGrading = Quiz::query()
            ->whereHas('section', fn ($sections) => $sections->whereIn('course_offering_id', $offeringIds))
            ->whereHas('attempts', fn ($q) => $q->where('status', 'submitted'))
            ->withCount(['attempts as pending_count' => fn ($q) => $q->where('status', 'submitted')])
            ->get();

        $filters = $request->validate(['course_offering_id' => ['nullable', 'uuid']]);
        $selectedOffering = null;
        $items = collect();

        if (isset($filters['course_offering_id'])) {
            $selectedOffering = $offerings->firstWhere('id', $filters['course_offering_id']);
            abort_unless($selectedOffering !== null, 404);
            $items = $this->quizzes->listForOffering($selectedOffering, $user);
        }

        return view('quizzes.index', [
            'title' => 'Kuis',
            'offerings' => $offerings,
            'selectedOffering' => $selectedOffering,
            'items' => $items,
            'pendingGrading' => $pendingGrading,
            'canManageSelected' => $selectedOffering !== null && $user->can('manageQuizzes', $selectedOffering),
        ]);
    }

    public function classIndex(CourseOffering $course_offering, Request $request): View
    {
        $items = $this->quizzes->listForOffering($course_offering, $request->user());

        return view('quizzes.class-index', [
            'title' => 'Kuis Kelas',
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'items' => $items,
            'sections' => $course_offering->sections()->get(),
            'canManage' => $request->user()->can('manageQuizzes', $course_offering),
            'classRoute' => $request->user()->hasAnyRole(['admin_prodi', 'super_admin'])
                ? 'admin.course-offerings.show'
                : 'my-classes.show',
        ]);
    }

    public function show(CourseOffering $course_offering, Quiz $quiz, Request $request): View
    {
        $this->assertBelongsToOffering($course_offering, $quiz);

        if ($request->user()->hasRole('mahasiswa')) {
            $info = $this->attempts->infoForStudent($quiz, $request->user());

            return view('quizzes.student-info', [
                'title' => $info['quiz']->title,
                'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
                ...$info,
            ]);
        }

        $quiz = $this->quizzes->findForViewer($quiz, $request->user());

        return view('quizzes.show', [
            'title' => $quiz->title,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $quiz,
            'sections' => $course_offering->sections()->get(),
            'canManage' => $request->user()->can('manageQuizzes', $course_offering),
        ]);
    }

    public function startAttempt(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $attempt = $this->attempts->startOrResume($quiz, $request->user());
        $status = $attempt->wasRecentlyCreated
            ? 'Percobaan kuis dimulai. Selamat mengerjakan.'
            : 'Melanjutkan percobaan kuis yang sedang berlangsung.';

        return redirect()
            ->route('my-classes.quizzes.take', [$course_offering, $quiz, $attempt])
            ->with('status', $status);
    }

    public function takeAttempt(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $attempt,
    ): View|RedirectResponse {
        $this->assertAttemptBelongsToQuiz($course_offering, $quiz, $attempt);
        $attempt = $this->attempts->getForStudent($attempt, $request->user());

        if ($attempt->status !== 'in_progress') {
            return redirect()
                ->route('my-classes.quizzes.result', [$course_offering, $quiz, $attempt])
                ->with('status', 'Percobaan kuis ini sudah dikumpulkan.');
        }

        return view('quizzes.take', [
            'title' => 'Mengerjakan: '.$attempt->quiz->title,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $attempt->quiz,
            'attempt' => $attempt,
            'answers' => $attempt->answers->keyBy('quiz_question_id'),
        ]);
    }

    public function saveAnswer(
        QuizAnswerRequest $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $attempt,
        QuizQuestion $question,
    ): JsonResponse {
        $this->assertAttemptBelongsToQuiz($course_offering, $quiz, $attempt);
        abort_unless($question->quiz_id === $quiz->id, 404);

        $answer = $this->attempts->saveAnswer(
            $attempt,
            $question,
            $request->validated(),
            $request->user(),
        );

        return response()->json([
            'data' => [
                'id' => $answer->id,
                'quiz_question_id' => $answer->quiz_question_id,
                'quiz_option_id' => $answer->quiz_option_id,
                'answer_text' => $answer->answer_text,
                'saved_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function submitAttempt(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $attempt,
    ): RedirectResponse {
        $this->assertAttemptBelongsToQuiz($course_offering, $quiz, $attempt);
        $attempt = $this->attempts->submit($attempt, $request->user());

        return redirect()
            ->route('my-classes.quizzes.result', [$course_offering, $quiz, $attempt])
            ->with('status', 'Jawaban kuis berhasil dikumpulkan.');
    }

    public function result(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizAttempt $attempt,
    ): View {
        $this->assertAttemptBelongsToQuiz($course_offering, $quiz, $attempt);
        $attempt = $this->attempts->getForStudent($attempt, $request->user());

        return view('quizzes.result', [
            'title' => 'Hasil: '.$attempt->quiz->title,
            'courseOffering' => $course_offering->loadMissing(['course', 'semester']),
            'quiz' => $attempt->quiz,
            'attempt' => $attempt,
            'answers' => $attempt->answers->keyBy('quiz_question_id'),
        ]);
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $quiz = $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return redirect()->route('my-classes.quizzes.show', [$course_offering, $quiz])
            ->with('status', 'Kuis berhasil dibuat sebagai draf.');
    }

    public function update(
        QuizRequest $request,
        CourseOffering $course_offering,
        Quiz $quiz,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->quizzes->update($course_offering, $quiz, $request->validated(), $request->user());

        return back()->with('status', 'Perubahan kuis berhasil disimpan.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $result = $this->quizzes->delete($course_offering, $quiz, $request->user());

        return redirect()->route('my-classes.quizzes.index', $course_offering)
            ->with('status', $result === null
                ? 'Kuis berhasil dihapus.'
                : 'Kuis memiliki percobaan dan telah ditutup agar riwayat tetap tersimpan.');
    }

    public function publish(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->quizzes->publish($course_offering, $quiz, $request->user());

        return back()->with('status', 'Kuis berhasil diterbitkan.');
    }

    public function close(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->quizzes->close($course_offering, $quiz, $request->user());

        return back()->with('status', 'Kuis berhasil ditutup.');
    }

    public function storeQuestion(
        QuizQuestionRequest $request,
        CourseOffering $course_offering,
        Quiz $quiz,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->questions->create($course_offering, $quiz, $request->validated(), $request->user());

        return back()->with('status', 'Soal berhasil ditambahkan.');
    }

    public function updateQuestion(
        QuizQuestionRequest $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizQuestion $question,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        abort_unless($question->quiz_id === $quiz->id, 404);
        $this->questions->update($course_offering, $quiz, $question, $request->validated(), $request->user());

        return back()->with('status', 'Soal berhasil diperbarui.');
    }

    public function destroyQuestion(
        Request $request,
        CourseOffering $course_offering,
        Quiz $quiz,
        QuizQuestion $question,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        abort_unless($question->quiz_id === $quiz->id, 404);
        $this->questions->delete($course_offering, $quiz, $question, $request->user());

        return back()->with('status', 'Soal berhasil dihapus.');
    }

    public function reorderQuestions(
        ReorderQuizQuestionsRequest $request,
        CourseOffering $course_offering,
        Quiz $quiz,
    ): RedirectResponse {
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->questions->reorder($quiz, $request->validated('ordered_ids'), $request->user());

        return back()->with('status', 'Urutan soal berhasil diperbarui.');
    }

    private function assertBelongsToOffering(CourseOffering $offering, Quiz $quiz): void
    {
        abort_unless($quiz->section?->course_offering_id === $offering->id, 404);
    }

    private function assertAttemptBelongsToQuiz(
        CourseOffering $offering,
        Quiz $quiz,
        QuizAttempt $attempt,
    ): void {
        $this->assertBelongsToOffering($offering, $quiz);
        abort_unless($attempt->quiz_id === $quiz->id, 404);
    }
}
