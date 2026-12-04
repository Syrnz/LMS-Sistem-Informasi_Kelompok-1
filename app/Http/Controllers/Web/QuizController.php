<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
<<<<<<< HEAD
use App\Http\Requests\Learning\QuizAnswerRequest;
use App\Http\Requests\Learning\QuizQuestionRequest;
use App\Http\Requests\Learning\QuizRequest;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizAttemptService;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizService;
use Illuminate\Http\JsonResponse;
=======
use App\Http\Requests\Learning\QuizQuestionRequest;
use App\Http\Requests\Learning\QuizRequest;
use App\Http\Requests\Learning\ReorderQuizQuestionsRequest;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizService;
>>>>>>> develop
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuizController extends Controller
{
    public function __construct(
        private readonly QuizService $quizzes,
        private readonly QuizQuestionService $questions,
<<<<<<< HEAD
        private readonly QuizAttemptService $attempts,
=======
>>>>>>> develop
    ) {}

    public function index(Request $request): View
    {
<<<<<<< HEAD
        $filters = $request->validate([
            'course_offering_id' => ['nullable', 'uuid'],
        ]);
        $offerings = $this->quizzes->availableOfferings($request->user());
        $selectedOffering = null;
        $items = collect();

        if (isset($filters['course_offering_id'])) {
            $selectedOffering = $offerings->firstWhere('id', $filters['course_offering_id']);
            abort_unless($selectedOffering !== null, 404);
            $items = $this->quizzes->listForOffering($selectedOffering, $request->user());
        }

        return view('quizzes.index', [
            'title' => 'Kuis',
            'offerings' => $offerings,
            'selectedOffering' => $selectedOffering,
            'items' => $items,
            'canManageSelected' => $selectedOffering !== null
                && $request->user()->can('manageQuizzes', $selectedOffering),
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
=======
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
>>>>>>> develop
        ]);
    }

    public function store(QuizRequest $request, CourseOffering $course_offering): RedirectResponse
    {
<<<<<<< HEAD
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
=======
        $this->quizzes->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Kuis berhasil disimpan sebagai draf.');
    }

    public function update(QuizRequest $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
>>>>>>> develop
        $this->quizzes->update($course_offering, $quiz, $request->validated(), $request->user());

        return back()->with('status', 'Perubahan kuis berhasil disimpan.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
<<<<<<< HEAD
        $this->assertBelongsToOffering($course_offering, $quiz);
        $result = $this->quizzes->delete($course_offering, $quiz, $request->user());

        return redirect()->route('my-classes.quizzes.index', $course_offering)
            ->with('status', $result === null
                ? 'Kuis berhasil dihapus.'
                : 'Kuis memiliki percobaan dan telah ditutup agar riwayat tetap tersimpan.');
=======
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->delete($quiz, $request->user());

        return back()->with('status', 'Kuis berhasil dihapus.');
>>>>>>> develop
    }

    public function publish(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
<<<<<<< HEAD
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->quizzes->publish($course_offering, $quiz, $request->user());
=======
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->publish($quiz, $request->user());
>>>>>>> develop

        return back()->with('status', 'Kuis berhasil diterbitkan.');
    }

    public function close(Request $request, CourseOffering $course_offering, Quiz $quiz): RedirectResponse
    {
<<<<<<< HEAD
        $this->assertBelongsToOffering($course_offering, $quiz);
        $this->quizzes->close($course_offering, $quiz, $request->user());
=======
        abort_unless($quiz->section?->course_offering_id === $course_offering->id, 404);
        $this->quizzes->close($quiz, $request->user());
>>>>>>> develop

        return back()->with('status', 'Kuis berhasil ditutup.');
    }

<<<<<<< HEAD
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
=======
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
>>>>>>> develop
    }
}
