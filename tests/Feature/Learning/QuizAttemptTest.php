<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

afterEach(function () {
    Carbon::setTestNow();
});

function asQuizAcademic(User $user)
{
    return test()->actingAs($user, 'sanctum')->withHeaders(statefulHeaders());
}

function quizAttemptOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Attempt '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'QA'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kelas Attempt '.$sequence,
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
}

function quizAttemptEnroll(User $student, CourseOffering $offering, string $status = 'active'): Enrollment
{
    return Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => $status,
    ]);
}

function quizAttemptStudent(CourseOffering $offering, string $nim, string $status = 'active'): User
{
    $student = makeStudentUser($nim);
    $student->assignRole('mahasiswa');
    quizAttemptEnroll($student, $offering, $status);

    return $student;
}

/** @param array<string, mixed> $overrides */
function quizAttemptQuiz(CourseOffering $offering, array $overrides = []): Quiz
{
    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Kuis',
        'position' => 1,
        'is_published' => true,
    ]);

    return Quiz::create(array_replace([
        'course_section_id' => $section->id,
        'title' => 'Kuis Uji',
        'description' => 'Kerjakan dengan teliti.',
        'duration_minutes' => 30,
        'open_at' => null,
        'close_at' => null,
        'max_attempts' => 2,
        'shuffle_questions' => false,
        'shuffle_options' => false,
        'result_visibility' => 'after_close',
        'status' => 'published',
        'created_by' => User::factory()->create()->id,
    ], $overrides));
}

/** @return array{0: QuizQuestion, 1: QuizOption, 2: QuizOption} */
function quizAttemptMultipleChoice(Quiz $quiz, float $points = 2, int $position = 1): array
{
    $question = QuizQuestion::create([
        'quiz_id' => $quiz->id,
        'question_text' => 'Soal pilihan ganda '.$position,
        'question_type' => 'multiple_choice',
        'points' => $points,
        'position' => $position,
    ]);
    $correct = QuizOption::create([
        'quiz_question_id' => $question->id,
        'option_text' => 'Empat',
        'is_correct' => true,
        'position' => 1,
    ]);
    $wrong = QuizOption::create([
        'quiz_question_id' => $question->id,
        'option_text' => 'Lima',
        'is_correct' => false,
        'position' => 2,
    ]);

    return [$question, $correct, $wrong];
}

function quizAttemptEssay(Quiz $quiz, float $points = 5, int $position = 1): QuizQuestion
{
    return QuizQuestion::create([
        'quiz_id' => $quiz->id,
        'question_text' => 'Jelaskan jawaban Anda.',
        'question_type' => 'essay',
        'points' => $points,
        'position' => $position,
    ]);
}

it('starts a quiz attempt and resumes the same attempt instead of duplicating it', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100001');

    $start = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.attempt_number', 1)
        ->assertJsonPath('data.questions.0.id', $question->id);
    $attemptId = $start->json('data.id');

    expect($attemptId)->toBeString()
        ->and(QuizAttempt::where('quiz_id', $quiz->id)->count())->toBe(1);

    $attempt = QuizAttempt::findOrFail($attemptId);
    expect($attempt->question_order)->toBe([$question->id])
        ->and($attempt->option_orders)->toHaveKey($question->id);

    asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertOk()
        ->assertJsonPath('data.id', $attemptId);

    expect(QuizAttempt::where('quiz_id', $quiz->id)->count())->toBe(1);
});

it('enforces the attempt limit and the quiz window with inclusive boundaries', function () {
    $offering = quizAttemptOffering();
    $limited = quizAttemptQuiz($offering, ['max_attempts' => 1]);
    quizAttemptMultipleChoice($limited);
    $student = quizAttemptStudent($offering, '241411100002');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$limited->id}/attempts")
        ->assertCreated()->json('data.id');
    asQuizAcademic($student)->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")
        ->assertOk()->assertJsonPath('data.status', 'graded');
    asQuizAcademic($student)->postJson("/api/v1/quizzes/{$limited->id}/attempts")
        ->assertUnprocessable()->assertJsonValidationErrors('quiz');

    Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00', 'UTC'));
    $windowed = quizAttemptQuiz($offering, [
        'open_at' => '2026-01-01 10:00:00',
        'close_at' => '2026-01-01 10:30:00',
        'duration_minutes' => 30,
    ]);
    quizAttemptMultipleChoice($windowed);
    $other = quizAttemptStudent($offering, '241411100003');

    $windowAttempt = asQuizAcademic($other)->postJson("/api/v1/quizzes/{$windowed->id}/attempts")
        ->assertCreated()->json('data.id');

    Carbon::setTestNow(Carbon::parse('2026-01-01 10:30:00', 'UTC'));
    asQuizAcademic($other)->putJson("/api/v1/quiz-attempts/{$windowAttempt}/answers/{$windowed->questions()->first()->id}", [
        'quiz_option_id' => $windowed->questions()->first()->options()->where('is_correct', true)->value('id'),
    ])->assertOk();

    Carbon::setTestNow(Carbon::parse('2026-01-01 10:30:01', 'UTC'));
    $late = quizAttemptQuiz($offering, [
        'open_at' => null,
        'close_at' => '2026-01-01 10:30:00',
    ]);
    quizAttemptMultipleChoice($late);
    $lateStudent = quizAttemptStudent($offering, '241411100004');
    asQuizAcademic($lateStudent)->postJson("/api/v1/quizzes/{$late->id}/attempts")
        ->assertUnprocessable()->assertJsonValidationErrors('quiz');

    Carbon::setTestNow(Carbon::parse('2026-01-01 09:59:59', 'UTC'));
    $future = quizAttemptQuiz($offering, ['open_at' => '2026-01-01 10:00:00']);
    quizAttemptMultipleChoice($future);
    asQuizAcademic($lateStudent)->postJson("/api/v1/quizzes/{$future->id}/attempts")
        ->assertUnprocessable()->assertJsonValidationErrors('quiz');
});

it('autosaves answers and rejects foreign questions, foreign options, and expired attempts', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $otherQuiz = quizAttemptQuiz($offering);
    [$otherQuestion, $otherCorrect] = quizAttemptMultipleChoice($otherQuiz);
    $student = quizAttemptStudent($offering, '241411100005');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');

    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$question->id}", [
        'quiz_option_id' => $correct->id,
    ])->assertOk()->assertJsonPath('data.quiz_option_id', $correct->id);

    expect(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $question->id)->value('quiz_option_id'))
        ->toBe($correct->id);

    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$question->id}", [
        'quiz_option_id' => $otherCorrect->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('quiz_option_id');

    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$otherQuestion->id}", [
        'quiz_option_id' => $otherCorrect->id,
    ])->assertNotFound();

    asQuizAcademic($student)->getJson("/api/v1/quiz-attempts/{$attemptId}")
        ->assertOk()->assertJsonMissingPath('data.questions.0.options.0.is_correct');

    $attempt = QuizAttempt::findOrFail($attemptId);
    $attempt->update(['started_at' => now()->subMinutes(31)]);

    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$question->id}", [
        'answer_text' => 'Terlambat',
    ])->assertUnprocessable()->assertJsonValidationErrors('attempt');

    expect($attempt->fresh()->status)->toBe('expired')
        ->and($attempt->fresh()->submitted_at)->not->toBeNull();
});

it('grades objective answers without negative scores and leaves essays for manual grading', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$first, $firstCorrect] = quizAttemptMultipleChoice($quiz, 2, 1);
    [$second, , $secondWrong] = quizAttemptMultipleChoice($quiz, 3, 2);
    $student = quizAttemptStudent($offering, '241411100006');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');
    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$first->id}", [
        'quiz_option_id' => $firstCorrect->id,
    ])->assertOk();
    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$second->id}", [
        'quiz_option_id' => $secondWrong->id,
    ])->assertOk();

    asQuizAcademic($student)->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'graded');

    $attempt = QuizAttempt::findOrFail($attemptId);
    expect((float) $attempt->score)->toBe(2.0)
        ->and($attempt->answers()->where('quiz_question_id', $first->id)->value('is_correct'))->toBeTrue()
        ->and((float) $attempt->answers()->where('quiz_question_id', $second->id)->value('score'))->toBe(0.0);

    $essayQuiz = quizAttemptQuiz($offering);
    [$essayQuestion] = [quizAttemptEssay($essayQuiz)];
    $essayStudent = quizAttemptStudent($offering, '241411100007');
    $essayAttemptId = asQuizAcademic($essayStudent)->postJson("/api/v1/quizzes/{$essayQuiz->id}/attempts")
        ->assertCreated()->json('data.id');
    asQuizAcademic($essayStudent)->putJson("/api/v1/quiz-attempts/{$essayAttemptId}/answers/{$essayQuestion->id}", [
        'answer_text' => 'Jawaban esai saya.',
    ])->assertOk();

    asQuizAcademic($essayStudent)->postJson("/api/v1/quiz-attempts/{$essayAttemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'submitted');

    $essayAttempt = QuizAttempt::findOrFail($essayAttemptId);
    $essayAnswer = QuizAnswer::where('quiz_attempt_id', $essayAttemptId)->firstOrFail();
    expect($essayAttempt->score)->toBeNull()
        ->and($essayAnswer->answer_text)->toBe('Jawaban esai saya.')
        ->and($essayAnswer->is_correct)->toBeNull()
        ->and($essayAnswer->score)->toBeNull();
});

it('finalizes expired attempts lazily and through the scheduled command idempotently', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100008');

    $lazyId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');
    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$lazyId}/answers/{$question->id}", [
        'quiz_option_id' => $correct->id,
    ])->assertOk();
    QuizAttempt::whereKey($lazyId)->update(['started_at' => now()->subMinutes(31)]);

    asQuizAcademic($student)->getJson("/api/v1/quiz-attempts/{$lazyId}")
        ->assertOk()->assertJsonPath('data.status', 'expired');

    $lazy = QuizAttempt::findOrFail($lazyId);
    expect($lazy->status)->toBe('expired')
        ->and((float) $lazy->score)->toBe(2.0);

    $scheduledQuiz = quizAttemptQuiz($offering, ['max_attempts' => 1]);
    quizAttemptMultipleChoice($scheduledQuiz);
    $scheduledStudent = quizAttemptStudent($offering, '241411100009');
    $scheduledId = asQuizAcademic($scheduledStudent)->postJson("/api/v1/quizzes/{$scheduledQuiz->id}/attempts")
        ->assertCreated()->json('data.id');
    QuizAttempt::whereKey($scheduledId)->update(['started_at' => now()->subMinutes(31)]);

    $this->artisan('lms:quiz-finalize-expired')->assertExitCode(0);
    $firstSubmittedAt = QuizAttempt::findOrFail($scheduledId)->submitted_at;
    expect(QuizAttempt::findOrFail($scheduledId)->status)->toBe('expired');

    $this->artisan('lms:quiz-finalize-expired')->assertExitCode(0);
    expect(QuizAttempt::findOrFail($scheduledId)->submitted_at->equalTo($firstSubmittedAt))->toBeTrue();
});

it('shuffles question and option order per attempt and keeps the order stable when resumed', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering, [
        'shuffle_questions' => true,
        'shuffle_options' => true,
    ]);

    $questions = [];
    foreach (range(1, 4) as $position) {
        [$question, $first, $second] = quizAttemptMultipleChoice($quiz, 1, $position);
        QuizOption::create([
            'quiz_question_id' => $question->id,
            'option_text' => 'Opsi tambahan '.$position,
            'is_correct' => false,
            'position' => 3,
        ]);
        $questions[$question->id] = collect([$first->id, $second->id])->push(
            QuizOption::where('quiz_question_id', $question->id)->where('position', 3)->value('id'),
        )->all();
    }

    $student = quizAttemptStudent($offering, '241411100010');
    $response = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated();
    $attemptId = $response->json('data.id');

    $attempt = QuizAttempt::findOrFail($attemptId);
    expect($attempt->question_order)->toHaveCount(4)
        ->and(collect($attempt->question_order)->sort()->values()->all())
        ->toBe(collect(array_keys($questions))->sort()->values()->all())
        ->and(array_keys($attempt->option_orders))->toHaveCount(4);

    foreach ($attempt->question_order as $questionId) {
        expect($attempt->option_orders[$questionId])->toHaveCount(3)
            ->and(collect($attempt->option_orders[$questionId])->sort()->values()->all())
            ->toBe(collect($questions[$questionId])->sort()->values()->all());
    }

    asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertOk()
        ->assertJsonPath('data.id', $attemptId);

    expect(QuizAttempt::findOrFail($attemptId)->question_order)->toBe($attempt->question_order);
});

it('never exposes answer keys in the api or web pages before results are visible', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$question] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100011');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');

    asQuizAcademic($student)->getJson("/api/v1/quiz-attempts/{$attemptId}")
        ->assertOk()
        ->assertJsonMissingPath('data.questions.0.options.0.is_correct')
        ->assertJsonPath('data.questions.0.answer', null);

    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/kerjakan/{$attemptId}")
        ->assertOk()
        ->assertDontSee('is_correct')
        ->assertDontSee('Jawaban benar');

    asQuizAcademic($student)->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")
        ->assertOk()->assertJsonPath('data.status', 'graded');

    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/hasil/{$attemptId}")
        ->assertOk()
        ->assertDontSee('Tinjauan jawaban')
        ->assertDontSee('Jawaban benar');
});

it('shows the review with answer keys after the quiz is closed when configured', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering, ['result_visibility' => 'after_submit']);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100012');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');
    asQuizAcademic($student)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$question->id}", [
        'quiz_option_id' => $correct->id,
    ])->assertOk();
    asQuizAcademic($student)->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")->assertOk();

    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/hasil/{$attemptId}")
        ->assertOk()
        ->assertSee('Tinjauan jawaban')
        ->assertSee('Jawaban benar');

    asQuizAcademic($student)->getJson("/api/v1/quiz-attempts/{$attemptId}")
        ->assertOk()
        ->assertJsonPath('data.results_visible', true)
        ->assertJsonPath('data.questions.0.options.0.is_correct', true);
});

it('prevents students from reading or changing attempts that are not theirs or belong to another quiz', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100013');
    $other = quizAttemptStudent($offering, '241411100014');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');

    asQuizAcademic($other)->getJson("/api/v1/quiz-attempts/{$attemptId}")->assertForbidden();
    asQuizAcademic($other)->putJson("/api/v1/quiz-attempts/{$attemptId}/answers/{$question->id}", [
        'quiz_option_id' => $correct->id,
    ])->assertForbidden();
    asQuizAcademic($other)->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")->assertForbidden();

    $lecturer = makeLecturerUser('0799000099');
    $lecturer->assignRole('dosen');
    asQuizAcademic($lecturer)->getJson("/api/v1/quiz-attempts/{$attemptId}")->assertForbidden();

    $anotherQuiz = quizAttemptQuiz($offering);
    quizAttemptMultipleChoice($anotherQuiz);
    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$anotherQuiz->id}/kerjakan/{$attemptId}")
        ->assertNotFound();
});

it('denies starting a quiz on an inactive class or without an active enrollment', function () {
    $inactive = quizAttemptOffering('completed');
    $inactiveQuiz = quizAttemptQuiz($inactive);
    quizAttemptMultipleChoice($inactiveQuiz);
    $student = quizAttemptStudent($inactive, '241411100015');

    asQuizAcademic($student)->postJson("/api/v1/quizzes/{$inactiveQuiz->id}/attempts")
        ->assertForbidden();

    $active = quizAttemptOffering();
    $quiz = quizAttemptQuiz($active);
    quizAttemptMultipleChoice($quiz);
    $outsider = makeStudentUser('241411100016');
    $outsider->assignRole('mahasiswa');

    asQuizAcademic($outsider)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertForbidden();
});

it('grants quiz image access only during an active attempt or visible results', function () {
    $offering = quizAttemptOffering();
    $lecturer = makeLecturerUser('0799000100');
    $lecturer->assignRole('dosen');
    $quiz = quizAttemptQuiz($offering);
    [$question] = quizAttemptMultipleChoice($quiz);
    $media = MediaFile::create([
        'uploaded_by' => $lecturer->id,
        'bucket' => 'lms-quiz-assets',
        'purpose' => 'quiz_asset',
        'path' => 'quiz/soal.png',
        'original_name' => 'soal.png',
        'mime_type' => 'image/png',
        'size_bytes' => 10,
    ]);
    $question->update(['media_file_id' => $media->id]);
    $student = quizAttemptStudent($offering, '241411100017');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/quiz-image');

    $attemptId = asQuizAcademic($student)->postJson("/api/v1/quizzes/{$quiz->id}/attempts")
        ->assertCreated()->json('data.id');
    $this->actingAs($student)->get(route('media.download', $media))->assertRedirect();

    QuizAttempt::whereKey($attemptId)->update([
        'started_at' => now()->subMinutes(31),
    ]);
    $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();

    QuizAttempt::whereKey($attemptId)->update([
        'status' => 'graded',
        'started_at' => now()->subMinutes(10),
    ]);
    $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();

    $quiz->update(['result_visibility' => 'after_submit']);
    $this->actingAs($student)->get(route('media.download', $media))->assertRedirect();
});

it('runs the student quiz flow through web pages and autosaves an answer', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering, ['result_visibility' => 'after_submit']);
    [$question, $correct] = quizAttemptMultipleChoice($quiz);
    $student = quizAttemptStudent($offering, '241411100018');

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}")
        ->assertOk()
        ->assertSee('Mulai percobaan')
        ->assertSee('Kuis Uji');

    $start = $this->actingAs($student)
        ->post("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/kerjakan");
    $attemptId = QuizAttempt::where('quiz_id', $quiz->id)->value('id');
    $start->assertRedirect(route('my-classes.quizzes.take', [$offering, $quiz, $attemptId]));

    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/kerjakan/{$attemptId}")
        ->assertOk()
        ->assertSee($question->question_text)
        ->assertSee('Kumpulkan jawaban');

    $this->actingAs($student)->putJson(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/kerjakan/{$attemptId}/soal/{$question->id}",
        ['quiz_option_id' => $correct->id],
    )->assertOk()->assertJsonPath('data.quiz_option_id', $correct->id);

    $submit = $this->actingAs($student)
        ->post("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/kerjakan/{$attemptId}/kumpulkan");
    $submit->assertRedirect(route('my-classes.quizzes.result', [$offering, $quiz, $attemptId]));

    $this->actingAs($student)
        ->get("/kelas-saya/{$offering->id}/kuis/{$quiz->id}/hasil/{$attemptId}")
        ->assertOk()
        ->assertSee('Tinjauan jawaban');
});

it('keeps quiz images available to the offering lecturer and program admin before publication', function () {
    $offering = quizAttemptOffering();
    $quiz = quizAttemptQuiz($offering, ['status' => 'draft']);
    $lecturer = makeLecturerUser('0799000101');
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);
    $admin = makeAdminProdi(studyProgram());
    $outsider = makeLecturerUser('0799000102');
    $outsider->assignRole('dosen');
    $uploader = User::factory()->create();
    $media = MediaFile::create([
        'uploaded_by' => $uploader->id,
        'bucket' => 'lms-quiz-assets',
        'purpose' => 'quiz_asset',
        'path' => 'quiz/draft.png',
        'original_name' => 'draft.png',
        'mime_type' => 'image/png',
        'size_bytes' => 10,
    ]);
    QuizQuestion::create([
        'quiz_id' => $quiz->id,
        'question_text' => 'Soal bergambar.',
        'question_type' => 'essay',
        'points' => 5,
        'position' => 1,
        'media_file_id' => $media->id,
    ]);
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/quiz-image');

    $this->actingAs($lecturer)->get(route('media.download', $media))->assertRedirect();
    $this->actingAs($admin)->get(route('media.download', $media))->assertRedirect();
    $this->actingAs($outsider)->get(route('media.download', $media))->assertForbidden();
});
