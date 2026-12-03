<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

/**
 * @return array{offering: CourseOffering, quiz: Quiz, student: User, section: CourseSection}
 */
function quizAttemptTestFixture(array $quizOverrides = []): array
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Attempt '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'AT'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kelas Attempt '.$sequence,
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Kuis',
        'position' => 1,
        'is_published' => true,
    ]);
    $student = makeStudentUser('231422'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);
    $quiz = Quiz::create(array_replace([
        'course_section_id' => $section->id,
        'title' => 'Kuis Attempt',
        'description' => 'Petunjuk pengerjaan',
        'duration_minutes' => 30,
        'open_at' => null,
        'close_at' => null,
        'max_attempts' => 2,
        'shuffle_questions' => false,
        'shuffle_options' => false,
        'result_visibility' => 'after_close',
        'status' => 'published',
        'created_by' => $student->id,
    ], $quizOverrides));

    return compact('offering', 'quiz', 'student', 'section');
}

/**
 * @return array{question: QuizQuestion, correct: QuizOption, incorrect: QuizOption}
 */
function quizAttemptTestQuestion(Quiz $quiz, string $text, float $points = 5): array
{
    $question = $quiz->questions()->create([
        'question_text' => $text,
        'question_type' => 'multiple_choice',
        'points' => $points,
        'position' => ((int) $quiz->questions()->max('position')) + 1,
    ]);
    $correct = $question->options()->create([
        'option_text' => 'Jawaban benar '.$text,
        'is_correct' => true,
        'position' => 1,
    ]);
    $incorrect = $question->options()->create([
        'option_text' => 'Jawaban salah '.$text,
        'is_correct' => false,
        'position' => 2,
    ]);

    return compact('question', 'correct', 'incorrect');
}

it('creates an attempt once and resumes it with the saved question and option order', function () {
    $fixture = quizAttemptTestFixture([
        'shuffle_questions' => true,
        'shuffle_options' => true,
    ]);
    $first = quizAttemptTestQuestion($fixture['quiz'], 'Soal pertama');
    $second = quizAttemptTestQuestion($fixture['quiz'], 'Soal kedua');
    $url = "/api/v1/quizzes/{$fixture['quiz']->id}/attempts";

    $started = asAcademic($fixture['student'])->postJson($url)
        ->assertCreated();
    $attemptId = $started->json('data.id');
    $savedOrder = QuizAttempt::findOrFail($attemptId);

    expect($savedOrder->question_order)->toHaveCount(2)
        ->and($savedOrder->option_orders)->toHaveCount(2)
        ->and(array_values($savedOrder->question_order))->toContain($first['question']->id, $second['question']->id);
    expect($started->getContent())->not->toContain('"is_correct"');

    $resumed = asAcademic($fixture['student'])->postJson($url)
        ->assertOk()
        ->assertJsonPath('data.id', $attemptId);

    expect($resumed->json('data.quiz.questions'))->toHaveCount(2)
        ->and(array_column($resumed->json('data.quiz.questions'), 'id'))->toBe($savedOrder->question_order);
});

it('rejects a new attempt after the maximum attempts have been used', function () {
    $fixture = quizAttemptTestFixture(['max_attempts' => 1]);
    quizAttemptTestQuestion($fixture['quiz'], 'Percobaan tunggal');
    $url = "/api/v1/quizzes/{$fixture['quiz']->id}/attempts";

    $attempt = asAcademic($fixture['student'])->postJson($url)->assertCreated();
    asAcademic($fixture['student'])->postJson("/api/v1/quiz-attempts/{$attempt->json('data.id')}/submit")
        ->assertOk()->assertJsonPath('data.status', 'graded');

    asAcademic($fixture['student'])->postJson($url)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quiz');

    expect(QuizAttempt::where('quiz_id', $fixture['quiz']->id)->count())->toBe(1);
});

it('autosaves an answer and rejects an option that belongs to a different question', function () {
    $fixture = quizAttemptTestFixture();
    $first = quizAttemptTestQuestion($fixture['quiz'], 'Soal A');
    $second = quizAttemptTestQuestion($fixture['quiz'], 'Soal B');
    $attempt = asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertCreated();
    $attemptId = $attempt->json('data.id');
    $url = "/api/v1/quiz-attempts/{$attemptId}/answers";

    asAcademic($fixture['student'])->putJson($url, [
        'quiz_question_id' => $first['question']->id,
        'quiz_option_id' => $first['correct']->id,
    ])->assertOk()->assertJsonPath('data.saved', true);

    asAcademic($fixture['student'])->putJson($url, [
        'quiz_question_id' => $first['question']->id,
        'quiz_option_id' => $second['correct']->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('quiz_option_id');

    expect(QuizAnswer::where('quiz_attempt_id', $attemptId)->count())->toBe(1)
        ->and(QuizAnswer::where('quiz_attempt_id', $attemptId)->value('quiz_option_id'))->toBe($first['correct']->id);
});

it('awards full points for correct answers and zero for incorrect or unanswered questions', function () {
    $fixture = quizAttemptTestFixture();
    $correctQuestion = quizAttemptTestQuestion($fixture['quiz'], 'Benar', 5);
    $incorrectQuestion = quizAttemptTestQuestion($fixture['quiz'], 'Salah', 3);
    $emptyQuestion = quizAttemptTestQuestion($fixture['quiz'], 'Kosong', 2);
    $attempt = asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertCreated();
    $attemptId = $attempt->json('data.id');

    foreach ([
        [$correctQuestion, $correctQuestion['correct']],
        [$incorrectQuestion, $incorrectQuestion['incorrect']],
    ] as [$questionData, $option]) {
        asAcademic($fixture['student'])->putJson("/api/v1/quiz-attempts/{$attemptId}/answers", [
            'quiz_question_id' => $questionData['question']->id,
            'quiz_option_id' => $option->id,
        ])->assertOk();
    }

    $submitted = asAcademic($fixture['student'])
        ->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'graded')
        ->assertJsonPath('data.score', 5);

    expect(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $correctQuestion['question']->id)->value('score'))->toBe('5.00')
        ->and(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $incorrectQuestion['question']->id)->value('score'))->toBe('0.00')
        ->and(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $emptyQuestion['question']->id)->value('score'))->toBe('0.00');
    expect($submitted->getContent())->not->toContain('"is_correct"');
});

it('leaves the total score pending when an attempt contains an essay', function () {
    $fixture = quizAttemptTestFixture();
    $objective = quizAttemptTestQuestion($fixture['quiz'], 'Objektif', 4);
    $essay = $fixture['quiz']->questions()->create([
        'question_text' => 'Jelaskan konsepnya.',
        'question_type' => 'essay',
        'points' => 10,
        'position' => 2,
    ]);
    $attempt = asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertCreated();
    $attemptId = $attempt->json('data.id');
    asAcademic($fixture['student'])->putJson("/api/v1/quiz-attempts/{$attemptId}/answers", [
        'quiz_question_id' => $essay->id,
        'answer_text' => 'Jawaban esai mahasiswa.',
    ])->assertOk();

    $submitted = asAcademic($fixture['student'])->postJson("/api/v1/quiz-attempts/{$attemptId}/submit")
        ->assertOk()
        ->assertJsonPath('data.status', 'submitted')
        ->assertJsonPath('data.score', null)
        ->assertJsonPath('data.score_status', 'menunggu_penilaian');

    expect(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $objective['question']->id)->value('score'))->toBe('0.00');
    expect($submitted->getContent())->not->toContain('"is_correct"');
});

it('expires an attempt when its duration deadline is reached on access', function () {
    $this->travelTo('2031-02-01 10:00:00');
    $fixture = quizAttemptTestFixture(['duration_minutes' => 1]);
    quizAttemptTestQuestion($fixture['quiz'], 'Waktu');
    $attempt = asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertCreated();
    $attemptId = $attempt->json('data.id');

    $this->travel(1)->minute();
    asAcademic($fixture['student'])->getJson("/api/v1/quiz-attempts/{$attemptId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'expired')
        ->assertJsonPath('data.score', 0);

    expect(QuizAttempt::findOrFail($attemptId)->status)->toBe('expired');
});

it('expires an attempt at close_at and rejects a late answer', function () {
    $this->travelTo('2031-02-01 10:00:00');
    $fixture = quizAttemptTestFixture([
        'duration_minutes' => 30,
        'close_at' => now()->addMinute(),
    ]);
    $question = quizAttemptTestQuestion($fixture['quiz'], 'Batas akhir');
    $attempt = asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertCreated();
    $attemptId = $attempt->json('data.id');

    $this->travel(1)->minute();
    asAcademic($fixture['student'])->putJson("/api/v1/quiz-attempts/{$attemptId}/answers", [
        'quiz_question_id' => $question['question']->id,
        'quiz_option_id' => $question['correct']->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('attempt');

    expect(QuizAttempt::findOrFail($attemptId)->status)->toBe('expired')
        ->and(QuizAnswer::where('quiz_attempt_id', $attemptId)->where('quiz_question_id', $question['question']->id)->value('score'))->toBe('0.00');
});

it('expires overdue attempts through the scheduled artisan command', function () {
    $this->travelTo('2031-02-01 10:00:00');
    $fixture = quizAttemptTestFixture(['duration_minutes' => 1]);
    $question = quizAttemptTestQuestion($fixture['quiz'], 'Command');
    $attempt = QuizAttempt::create([
        'quiz_id' => $fixture['quiz']->id,
        'student_id' => $fixture['student']->student->id,
        'attempt_number' => 1,
        'started_at' => now()->subMinutes(2),
        'status' => 'in_progress',
        'question_order' => [$question['question']->id],
        'option_orders' => [$question['question']->id => [$question['correct']->id, $question['incorrect']->id]],
    ]);

    $this->artisan('lms:expire-quiz-attempts')->assertSuccessful();

    expect($attempt->fresh()->status)->toBe('expired')
        ->and($attempt->fresh()->score)->toBe('0.00')
        ->and(DB::table('audit_logs')->where('action', 'quiz_attempt.expired')->where('entity_id', $attempt->id)->exists())->toBeTrue();
});

it('returns 403 when another student accesses an attempt', function () {
    $fixture = quizAttemptTestFixture();
    $attempt = QuizAttempt::create([
        'quiz_id' => $fixture['quiz']->id,
        'student_id' => $fixture['student']->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
        'question_order' => [],
        'option_orders' => [],
    ]);
    $otherStudent = makeStudentUser('231499999999');
    $otherStudent->assignRole('mahasiswa');
    $otherStudentToken = $otherStudent->createToken('quiz-attempt-other')->plainTextToken;

    $this->withToken($otherStudentToken)->getJson("/api/v1/quiz-attempts/{$attempt->id}")
        ->assertForbidden();

    expect(QuizAnswer::where('quiz_attempt_id', $attempt->id)->exists())->toBeFalse();
});

it('returns 403 when another student autosaves an answer to an attempt', function () {
    $fixture = quizAttemptTestFixture();
    $question = quizAttemptTestQuestion($fixture['quiz'], 'Jawaban privat');
    $attempt = QuizAttempt::create([
        'quiz_id' => $fixture['quiz']->id,
        'student_id' => $fixture['student']->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
        'question_order' => [$question['question']->id],
        'option_orders' => [$question['question']->id => [$question['correct']->id, $question['incorrect']->id]],
    ]);
    $otherStudent = makeStudentUser('231499999998');
    $otherStudent->assignRole('mahasiswa');
    $otherStudentToken = $otherStudent->createToken('quiz-answer-other')->plainTextToken;

    $this->withToken($otherStudentToken)->putJson("/api/v1/quiz-attempts/{$attempt->id}/answers", [
        'quiz_question_id' => $question['question']->id,
        'quiz_option_id' => $question['correct']->id,
    ])->assertForbidden();

    expect(QuizAnswer::where('quiz_attempt_id', $attempt->id)->exists())->toBeFalse();
});

it('rejects starting a quiz before open_at and at the exclusive close_at boundary', function (string $boundary, string $expectedMessage) {
    $this->travelTo('2031-02-01 10:00:00');
    $quizOverrides = $boundary === 'before_open'
        ? ['open_at' => now()->addMinute()]
        : ['close_at' => now()];
    $fixture = quizAttemptTestFixture($quizOverrides);

    asAcademic($fixture['student'])
        ->postJson("/api/v1/quizzes/{$fixture['quiz']->id}/attempts")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quiz')
        ->assertJsonPath('errors.quiz.0', $expectedMessage);

    expect(QuizAttempt::where('quiz_id', $fixture['quiz']->id)->exists())->toBeFalse();
})->with([
    'before opening time' => ['before_open', 'Kuis ini belum dibuka.'],
    'at the close boundary' => ['at_close', 'Waktu pengerjaan kuis telah ditutup.'],
]);
