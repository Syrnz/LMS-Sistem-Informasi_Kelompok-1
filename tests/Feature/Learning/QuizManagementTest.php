<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

function quizTestOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Quiz '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'KZ'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kuis Uji '.$sequence,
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

function quizTestLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0811'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function quizTestSection(CourseOffering $offering): CourseSection
{
    return CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Kuis',
        'position' => 1,
        'is_published' => true,
    ]);
}

function quizTestPayload(CourseSection $section): array
{
    return [
        'course_section_id' => $section->id,
        'title' => 'Kuis Sistem Informasi',
        'description' => 'Kerjakan tepat waktu.',
        'duration_minutes' => 30,
        'max_attempts' => 2,
        'shuffle_questions' => true,
        'shuffle_options' => true,
        'result_visibility' => 'after_submit',
    ];
}

it('creates quizzes and objective essay questions through the api', function () {
    $offering = quizTestOffering();
    $lecturer = quizTestLecturer($offering);
    $section = quizTestSection($offering);
    $base = "/api/v1/course-offerings/{$offering->id}/quizzes";

    $response = asAcademic($lecturer)->postJson($base, quizTestPayload($section))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.result_visibility', 'after_submit');
    $quizId = $response->json('data.id');

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quizId}/questions", [
        'question_text' => 'Pilihan yang benar?',
        'question_type' => 'multiple_choice',
        'points' => 10,
        'options' => [
            ['option_text' => 'Salah', 'is_correct' => false],
            ['option_text' => 'Benar', 'is_correct' => true],
        ],
    ])->assertCreated()->assertJsonPath('data.options.0.is_correct', false);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quizId}/questions", [
        'question_text' => 'Jelaskan jawaban Anda.',
        'question_type' => 'essay',
        'points' => 20,
    ])->assertCreated()->assertJsonPath('data.options', []);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quizId}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');

    expect(QuizQuestion::count())->toBe(2)
        ->and(DB::table('audit_logs')->whereIn('action', ['quiz.created', 'quiz_question.created', 'quiz.published'])->count())->toBe(4);
});

it('rejects an objective question without exactly one correct option', function () {
    $offering = quizTestOffering();
    $lecturer = quizTestLecturer($offering);
    $section = quizTestSection($offering);
    $quiz = Quiz::create([
        ...quizTestPayload($section),
        'status' => 'draft',
        'created_by' => $lecturer->id,
    ]);

    asAcademic($lecturer)->postJson("/api/v1/quizzes/{$quiz->id}/questions", [
        'question_text' => 'Tidak valid',
        'question_type' => 'multiple_choice',
        'points' => 5,
        'options' => [
            ['option_text' => 'A', 'is_correct' => false],
            ['option_text' => 'B', 'is_correct' => false],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('options');

    expect(QuizQuestion::count())->toBe(0);
});

it('locks question content after an attempt exists', function () {
    $offering = quizTestOffering();
    $lecturer = quizTestLecturer($offering);
    $section = quizTestSection($offering);
    $quiz = Quiz::create([
        ...quizTestPayload($section),
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pertanyaan',
        'question_type' => 'multiple_choice',
        'points' => 5,
        'position' => 1,
    ]);

    $student = makeStudentUser('231411109901');
    $student->assignRole('mahasiswa');
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now(),
        'status' => 'in_progress',
    ]);

    asAcademic($lecturer)->putJson("/api/v1/quiz-questions/{$question->id}", [
        'question_text' => 'Diubah',
    ])->assertUnprocessable()->assertJsonValidationErrors('quiz');

    expect($question->fresh()->question_text)->toBe('Pertanyaan');
});

it('does not expose correct answers to students', function () {
    $offering = quizTestOffering();
    $lecturer = quizTestLecturer($offering);
    $section = quizTestSection($offering);
    $quiz = Quiz::create([
        ...quizTestPayload($section),
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pertanyaan',
        'question_type' => 'multiple_choice',
        'points' => 5,
        'position' => 1,
    ]);
    $question->options()->create(['option_text' => 'Benar', 'is_correct' => true, 'position' => 1]);

    $student = makeStudentUser('231411109902');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $response = asAcademic($student)->getJson("/api/v1/quizzes/{$quiz->id}")
        ->assertOk();
    expect($response->json('data.questions.0.options.0'))->not->toHaveKey('is_correct');
});
