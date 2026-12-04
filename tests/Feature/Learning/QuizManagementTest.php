<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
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

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/quizzes",
        quizManagementPayload($section),
    )->assertCreated();
    $this->actingAs($admin)->get('/kuis')->assertOk()->assertSee('Pilih kelas');
    $this->actingAs($admin)->get("/kelas-saya/{$offering->id}/kuis")
        ->assertOk()->assertSee(route('admin.course-offerings.show', $offering), false);

    expect(Quiz::count())->toBe(1);
});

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
