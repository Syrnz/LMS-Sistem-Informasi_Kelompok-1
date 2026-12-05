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
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\Learning\QuizQuestionService;
use App\Services\Learning\QuizService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

function quizManagementOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Kuis '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'QZ'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kelas Kuis '.$sequence,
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

function quizManagementLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0799'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function quizManagementSection(CourseOffering $offering, bool $published = true): CourseSection
{
    return CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Kuis',
        'position' => 1,
        'is_published' => $published,
    ]);
}

function quizManagementPayload(CourseSection $section, array $overrides = []): array
{
    return array_replace([
        'course_section_id' => $section->id,
        'title' => 'Kuis Pemrograman',
        'description' => 'Kerjakan soal berikut.',
        'duration_minutes' => 30,
        'open_at' => null,
        'close_at' => null,
        'max_attempts' => 2,
        'shuffle_questions' => false,
    ], $overrides);
}

function quizQuestionPayload(array $overrides = []): array
{
    return array_replace([
        'question_text' => 'Apa hasil 2 + 2?',
        'question_type' => 'multiple_choice',
        'points' => 2,
        'options' => [
            ['text' => '4', 'is_correct' => true],
            ['text' => '5', 'is_correct' => false],
        ],
    ], $overrides);
}

it('creates and publishes quizzes through the api for an authorized lecturer', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);

    $quizResponse = asAcademic($lecturer)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section),
    )->assertCreated()->assertJsonPath('data.status', 'draft');
    $quizId = $quizResponse->json('data.id');

    asAcademic($lecturer)->postJson(
        "/api/v1/quizzes/{$quizId}/questions",
        quizQuestionPayload(),
    )->assertCreated()->assertJsonPath('data.options.0.is_correct', true);
    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quizId}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');

    expect(Quiz::findOrFail($quizId)->status)->toBe('published')
        ->and(DB::table('audit_logs')->where('action', 'quiz.published')->exists())->toBeTrue();
});

it('shows only published quiz metadata to enrolled students without exposing answer keys', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    app(QuizQuestionService::class)
        ->create($offering, $quiz, quizQuestionPayload(), $lecturer);
    $quiz->update(['status' => 'published']);

    $student = makeStudentUser('231411109811');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/quizzes")
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Kuis Pemrograman')
        ->assertJsonMissingPath('data.0.questions')
        ->assertDontSee('is_correct');
    asAcademic($student)->getJson("/api/v1/quizzes/{$quiz->id}/questions")->assertForbidden();
});

it('validates quiz attempts and question points and requires publishable content', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering, false);

    asAcademic($lecturer)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section, ['max_attempts' => 11]),
    )->assertUnprocessable()->assertJsonValidationErrors('max_attempts');
    asAcademic($lecturer)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section, [
            'open_at' => '2026-12-10T12:00',
            'close_at' => '2026-12-10T11:00',
        ]),
    )->assertUnprocessable()->assertJsonValidationErrors('close_at');

    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/publish")
        ->assertUnprocessable()->assertJsonValidationErrors('course_section_id');
    $section->update(['is_published' => true]);
    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/publish")
        ->assertUnprocessable()->assertJsonValidationErrors('questions');

    asAcademic($lecturer)->postJson(
        "/api/v1/quizzes/{$quiz->id}/questions",
        quizQuestionPayload(['points' => 0]),
    )->assertUnprocessable()->assertJsonValidationErrors('points');
    expect($quiz->questions()->count())->toBe(0);

    asAcademic($lecturer)->postJson(
        "/api/v1/quizzes/{$quiz->id}/questions",
        quizQuestionPayload(),
    )->assertCreated();
    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');
});

it('allows scoped program administrators to manage quizzes', function () {
    $offering = quizManagementOffering();
    $section = quizManagementSection($offering);
    $admin = makeAdminProdi(studyProgram(), 'quiz-admin@trunojoyo.ac.id');

    $created = asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section),
    )->assertCreated();
    $this->actingAs($admin)->get('/kuis')->assertOk()->assertSee('Pilih kelas');
    $this->actingAs($admin)->get("/kelas-saya/{$offering->id}/kuis")
        ->assertOk()->assertSee(route('admin.course-offerings.show', $offering), false);
    $this->actingAs($admin)->get("/kelas-saya/{$offering->id}/kuis/{$created->json('data.id')}")
        ->assertOk()->assertSee('Pengaturan kuis');

    expect(Quiz::count())->toBe(1);
});

it('creates a quiz, manages mixed question types, and publishes it through the teacher web flow', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);

    $created = $this->actingAs($lecturer)->post(
        "/kelas-saya/{$offering->id}/kuis",
        quizManagementPayload($section),
    );
    $quiz = Quiz::query()->firstOrFail();
    $detailUrl = route('my-classes.quizzes.show', [$offering, $quiz]);

    $created->assertRedirect($detailUrl);
    $this->actingAs($lecturer)->get($detailUrl)->assertOk()->assertSee('Pengaturan kuis');

    $multipleChoice = $this->actingAs($lecturer)->post(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/soal",
        quizQuestionPayload(['image' => UploadedFile::fake()->image('soal-kuis.png')]),
    );
    $multipleChoice->assertRedirect();
    $multipleChoiceQuestion = QuizQuestion::query()->where('quiz_id', $quiz->id)->firstOrFail();
    expect($multipleChoiceQuestion->question_type)->toBe('multiple_choice')
        ->and($multipleChoiceQuestion->media_file_id)->not->toBeNull();

    $trueFalse = $this->actingAs($lecturer)->post(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/soal",
        quizQuestionPayload([
            'question_text' => 'Benar atau salah?',
            'question_type' => 'true_false',
            'options' => [
                ['text' => 'Benar', 'is_correct' => true],
                ['text' => 'Salah', 'is_correct' => false],
            ],
        ]),
    );
    $trueFalse->assertRedirect();
    $trueFalseQuestion = QuizQuestion::query()->where('quiz_id', $quiz->id)
        ->where('question_type', 'true_false')->firstOrFail();

    $essay = $this->actingAs($lecturer)->post(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/soal",
        quizQuestionPayload([
            'question_text' => 'Jelaskan jawaban Anda.',
            'question_type' => 'essay',
            'options' => [],
        ]),
    );
    $essay->assertRedirect();
    $essayQuestion = QuizQuestion::query()->where('quiz_id', $quiz->id)
        ->where('question_type', 'essay')->firstOrFail();

    $this->actingAs($lecturer)->put(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/soal/{$multipleChoiceQuestion->id}",
        ['question_text' => 'Soal pilihan ganda diperbarui.'],
    )->assertRedirect();
    expect($multipleChoiceQuestion->fresh()->question_text)->toBe('Soal pilihan ganda diperbarui.');

    $this->actingAs($lecturer)->delete(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/soal/{$trueFalseQuestion->id}",
    )->assertRedirect();
    expect(QuizQuestion::find($trueFalseQuestion->id))->toBeNull();

    $this->actingAs($lecturer)->post(
        "/kelas-saya/{$offering->id}/kuis/{$quiz->id}/terbitkan",
    )->assertRedirect();
    expect($quiz->fresh()->status)->toBe('published')
        ->and(QuizQuestion::find($essayQuestion->id))->not->toBeNull();
});

it('enforces quiz access for each role across web and API routes', function (
    string $actorType,
    int $showStatus,
    int $manageStatus,
    int $readStatus,
    int $writeStatus,
) {
    $offering = quizManagementOffering();
    $section = quizManagementSection($offering);
    $coordinator = quizManagementLecturer($offering, 'coordinator');
    $student = makeStudentUser('231411109816');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $quiz = app(QuizService::class)->create(
        $offering,
        quizManagementPayload($section, ['result_visibility' => 'after_submit']),
        $coordinator,
    );
    $question = app(QuizQuestionService::class)->create(
        $offering,
        $quiz,
        quizQuestionPayload([
            'question_type' => 'essay',
            'points' => 10,
            'options' => [],
        ]),
        $coordinator,
    );
    $managementQuiz = app(QuizService::class)->create(
        $offering,
        quizManagementPayload($section, ['title' => 'Kuis Matriks Manajemen']),
        $coordinator,
    );
    $actor = match ($actorType) {
        'super_admin' => makeSuperAdmin(),
        'admin_prodi_same_program' => makeAdminProdi(studyProgram(), 'quiz-matrix-admin@trunojoyo.ac.id'),
        'admin_prodi_other_program' => makeAdminProdi(otherProgram(), 'quiz-matrix-other-admin@trunojoyo.ac.id'),
        'kaprodi' => tap(User::factory()->create(['email' => 'quiz-matrix-kaprodi@trunojoyo.ac.id']))
            ->assignRole('kaprodi'),
        'dosen_coordinator' => $coordinator,
        'dosen_lecturer' => quizManagementLecturer($offering, 'lecturer'),
        'dosen_assistant' => quizManagementLecturer($offering, 'assistant'),
        'mahasiswa_enrolled' => $student,
        'mahasiswa_not_enrolled' => tap(makeStudentUser('231411109817'))->assignRole('mahasiswa'),
    };
    $quiz->update(['status' => 'published']);
    $attempt = QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now()->subMinutes(5),
        'submitted_at' => now(),
        'status' => 'submitted',
    ]);
    $answer = QuizAnswer::create([
        'quiz_attempt_id' => $attempt->id,
        'quiz_question_id' => $question->id,
        'answer_text' => 'Jawaban matriks.',
    ]);

    $quizUrl = "/kelas-saya/{$offering->id}/kuis/{$quiz->id}";
    $offeringQuizzesUrl = "/api/v1/course-offerings/{$offering->id}/quizzes";
    $apiQuizUrl = "/api/v1/quizzes/{$quiz->id}";
    $questionStoreUrl = "/api/v1/quizzes/{$managementQuiz->id}/questions";
    $questionIndexUrl = "/api/v1/quizzes/{$managementQuiz->id}/questions";
    $gradingIndexUrl = "/api/v1/quizzes/{$quiz->id}/grading/attempts";
    $gradingAttemptUrl = $gradingIndexUrl.'/'.$attempt->id;
    $gradingReportUrl = "/api/v1/quizzes/{$quiz->id}/grading/report";
    $gradingCsvUrl = $gradingReportUrl.'.csv';
    $offeringReportUrl = "/api/v1/course-offerings/{$offering->id}/quiz-report";
    $offeringCsvUrl = $offeringReportUrl.'.csv';
    $gradeUrl = "/api/v1/quizzes/{$quiz->id}/grading/attempts/{$attempt->id}/answers/{$answer->id}";
    $studentAttemptUrl = "/api/v1/quiz-attempts/{$attempt->id}";

    $manageResponse = asAcademic($actor)->postJson($questionStoreUrl, quizQuestionPayload([
        'question_text' => 'Pertanyaan matriks '.$actorType,
        'question_type' => 'essay',
        'options' => [],
    ]));
    expect($manageResponse->status())->toBe($manageStatus, "{$actorType} question management access");

    $questionReadStatus = $manageStatus === 201 ? 200 : 403;
    expect(asAcademic($actor)->getJson($offeringQuizzesUrl)->status())->toBe($showStatus)
        ->and(asAcademic($actor)->getJson($apiQuizUrl)->status())->toBe($showStatus)
        ->and(asAcademic($actor)->getJson($questionIndexUrl)->status())->toBe($questionReadStatus)
        ->and(asAcademic($actor)->getJson($gradingIndexUrl)->status())->toBe($readStatus)
        ->and(asAcademic($actor)->getJson($gradingAttemptUrl)->status())->toBe($readStatus)
        ->and(asAcademic($actor)->getJson($gradingReportUrl)->status())->toBe($readStatus)
        ->and(asAcademic($actor)->get($gradingCsvUrl)->getStatusCode())->toBe($readStatus)
        ->and(asAcademic($actor)->getJson($offeringReportUrl)->status())->toBe($readStatus)
        ->and(asAcademic($actor)->get($offeringCsvUrl)->getStatusCode())->toBe($readStatus);
    expect(asAcademic($actor)->putJson($gradeUrl, ['score' => 4])->status())->toBe($writeStatus);
    expect(asAcademic($actor)->getJson($studentAttemptUrl)->status())
        ->toBe($actorType === 'mahasiswa_enrolled' ? 200 : 403);
    expect($this->actingAs($actor)->get($quizUrl)->status())->toBe($showStatus);
    expect($answer->fresh()->score)->toBe($writeStatus === 200 ? '4.00' : null);
})->with([
    'super admin' => ['super_admin', 200, 201, 200, 200],
    'admin prodi same program' => ['admin_prodi_same_program', 200, 201, 200, 200],
    'admin prodi other program' => ['admin_prodi_other_program', 403, 403, 403, 403],
    'kaprodi' => ['kaprodi', 403, 403, 403, 403],
    'dosen coordinator' => ['dosen_coordinator', 200, 201, 200, 200],
    'dosen lecturer' => ['dosen_lecturer', 200, 201, 200, 200],
    'dosen assistant' => ['dosen_assistant', 200, 403, 200, 403],
    'mahasiswa enrolled' => ['mahasiswa_enrolled', 200, 403, 403, 403],
    'mahasiswa not enrolled' => ['mahasiswa_not_enrolled', 403, 403, 403, 403],
]);

it('denies quiz management to teaching assistants', function () {
    $offering = quizManagementOffering();
    $assistant = quizManagementLecturer($offering, 'assistant');
    $section = quizManagementSection($offering);

    asAcademic($assistant)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section),
    )->assertForbidden();

    expect(Quiz::count())->toBe(0);
});

it('supports reading and deleting quiz questions through the api', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    $created = asAcademic($lecturer)->postJson(
        "/api/v1/quizzes/{$quiz->id}/questions",
        quizQuestionPayload(),
    )->assertCreated();
    $questionId = $created->json('data.id');

    asAcademic($lecturer)->getJson("/api/v1/quizzes/{$quiz->id}/questions")
        ->assertOk()->assertJsonCount(1, 'data');
    asAcademic($lecturer)->getJson("/api/v1/quizzes/{$quiz->id}/questions/{$questionId}")
        ->assertOk()->assertJsonPath('data.options.0.is_correct', true);
    asAcademic($lecturer)->putJson("/api/v1/quizzes/{$quiz->id}/questions/{$questionId}", [
        'question_text' => 'Soal yang sudah diperbarui.',
    ])->assertOk()->assertJsonPath('data.question_text', 'Soal yang sudah diperbarui.');
    asAcademic($lecturer)->putJson("/api/v1/quizzes/{$quiz->id}/questions/{$questionId}", [
        'question_type' => 'essay',
    ])->assertOk()->assertJsonCount(0, 'data.options');
    asAcademic($lecturer)->deleteJson("/api/v1/quizzes/{$quiz->id}/questions/{$questionId}")->assertNoContent();
    asAcademic($lecturer)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertNoContent();

    expect(QuizQuestion::find($questionId))->toBeNull()
        ->and(Quiz::find($quiz->id))->toBeNull();
});

it('reorders only the quiz questions and rejects reordering after an attempt', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)->create($offering, quizManagementPayload($section), $lecturer);
    $first = app(QuizQuestionService::class)->create($offering, $quiz, quizQuestionPayload(), $lecturer);
    $second = app(QuizQuestionService::class)->create($offering, $quiz, quizQuestionPayload([
        'question_text' => 'Soal kedua.',
    ]), $lecturer);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/questions/reorder", [
        'ordered_ids' => [$second->id, $first->id],
    ])->assertNoContent();
    expect($second->fresh()->position)->toBe(1)
        ->and($first->fresh()->position)->toBe(2);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/questions/reorder", [
        'ordered_ids' => [$first->id, $first->id],
    ])->assertUnprocessable()->assertJsonValidationErrors(['ordered_ids.0', 'ordered_ids.1']);

    $student = makeStudentUser('231411109818');
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
    ]);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/questions/reorder", [
        'ordered_ids' => [$first->id, $second->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('quiz');
});

it('locks quiz and question structure after the first attempt and prevents deleting its section', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    $question = app(QuizQuestionService::class)
        ->create($offering, $quiz, quizQuestionPayload(), $lecturer);
    $student = makeStudentUser('231411109812');
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'submitted_at' => now(),
        'status' => 'submitted',
    ]);

    asAcademic($lecturer)->putJson("/api/v1/quizzes/{$quiz->id}", ['max_attempts' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors('max_attempts');
    asAcademic($lecturer)->putJson("/api/v1/quizzes/{$quiz->id}/questions/{$question->id}", [
        'question_text' => 'Soal telah diubah.',
    ])->assertUnprocessable()->assertJsonValidationErrors('quiz');
    asAcademic($lecturer)->deleteJson("/api/v1/quizzes/{$quiz->id}")
        ->assertOk()->assertJsonPath('data.status', 'closed');
    asAcademic($lecturer)->deleteJson("/api/v1/course-offerings/{$offering->id}/sections/{$section->id}")
        ->assertUnprocessable()->assertJsonValidationErrors('section');

    expect($quiz->fresh()->max_attempts)->toBe(2)
        ->and($quiz->fresh()->status)->toBe('closed')
        ->and($question->fresh()->question_text)->toBe('Apa hasil 2 + 2?')
        ->and(CourseSection::find($section->id))->not->toBeNull();
});

it('replaces and removes a question image and cleans up the previous private media', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);

    $created = asAcademic($lecturer)->postJson(
        "/api/v1/quizzes/{$quiz->id}/questions",
        quizQuestionPayload(['image' => UploadedFile::fake()->image('soal-lama.png')]),
    )->assertCreated();
    $questionId = $created->json('data.id');
    $oldMedia = MediaFile::findOrFail($created->json('data.image.id'));
    Storage::disk('supabase')->assertExists($oldMedia->path);

    $replaced = asAcademic($lecturer)->putJson(
        "/api/v1/quizzes/{$quiz->id}/questions/{$questionId}",
        ['image' => UploadedFile::fake()->image('soal-baru.png')],
    )->assertOk();
    $newMedia = MediaFile::findOrFail($replaced->json('data.image.id'));

    expect(MediaFile::find($oldMedia->id))->toBeNull()
        ->and(QuizQuestion::findOrFail($questionId)->media_file_id)->toBe($newMedia->id);
    Storage::disk('supabase')->assertMissing($oldMedia->path);
    Storage::disk('supabase')->assertExists($newMedia->path);

    asAcademic($lecturer)->putJson(
        "/api/v1/quizzes/{$quiz->id}/questions/{$questionId}",
        ['remove_image' => true],
    )->assertOk();

    expect(QuizQuestion::findOrFail($questionId)->media_file_id)->toBeNull()
        ->and(MediaFile::find($newMedia->id))->toBeNull();
    Storage::disk('supabase')->assertMissing($newMedia->path);
});

it('grants quiz image access only to enrolled students while the quiz is available', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    $question = app(QuizQuestionService::class)->create(
        $offering,
        $quiz,
        quizQuestionPayload(['image' => UploadedFile::fake()->image('soal.png')]),
        $lecturer,
    );
    $quiz->update(['status' => 'published']);
    $student = makeStudentUser('231411109814');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);
    $otherStudent = makeStudentUser('231411109815');
    $otherStudent->assignRole('mahasiswa');
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
    ]);
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/quiz-image');

    $this->actingAs($student)->get(route('media.download', $question->mediaFile))
        ->assertRedirect('https://storage.example.test/quiz-image');
    $this->actingAs($otherStudent)->get(route('media.download', $question->mediaFile))->assertForbidden();
});

it('shows class quiz navigation and student attempt status with remaining attempts', function () {
    $offering = quizManagementOffering();
    $lecturer = quizManagementLecturer($offering);
    $section = quizManagementSection($offering);
    $quiz = app(QuizService::class)
        ->create($offering, quizManagementPayload($section), $lecturer);
    $quiz->update(['status' => 'published']);

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Materi')
        ->assertSee('Presensi')
        ->assertSee('Tugas')
        ->assertSee(route('my-classes.quizzes.index', $offering), false);
    $this->actingAs($lecturer)->get('/kuis')
        ->assertOk()
        ->assertSee('Pilih kelas');
    $this->actingAs($lecturer)->get('/kuis?course_offering_id='.$offering->id)
        ->assertOk()
        ->assertSee('Tambah atau kelola kuis');

    $student = makeStudentUser('231411109813');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'submitted_at' => now(),
        'status' => 'submitted',
    ]);
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee(route('my-classes.quizzes.index', $offering), false);
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/kuis")
        ->assertOk()
        ->assertSee('Sudah dikumpulkan')
        ->assertSee('Sisa percobaan: 1 dari 2');
});
