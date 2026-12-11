<?php

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function gbOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2025/2026 Buku '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'GB'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Buku Nilai Uji '.$sequence,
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

function gbLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0766'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function gbStudent(CourseOffering $offering, string $status = 'active'): User
{
    static $sequence = 0;
    $sequence++;
    $student = makeStudentUser('2104'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT));
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'enrolled_at' => now(),
        'status' => $status,
    ]);

    return $student;
}

function gbSection(CourseOffering $offering): CourseSection
{
    return CourseSection::firstOrCreate(
        ['course_offering_id' => $offering->id, 'title' => 'Bagian Buku'],
        ['position' => 1, 'is_published' => true],
    );
}

function gbAssignment(CourseOffering $offering, User $creator, float $maxScore): Assignment
{
    return Assignment::create([
        'course_section_id' => gbSection($offering)->id,
        'title' => 'Tugas '.Str::random(4),
        'max_score' => $maxScore,
        'status' => 'published',
        'created_by' => $creator->id,
    ]);
}

function gbQuiz(CourseOffering $offering, User $creator, float $points): Quiz
{
    $quiz = Quiz::create([
        'course_section_id' => gbSection($offering)->id,
        'title' => 'Kuis '.Str::random(4),
        'duration_minutes' => 30,
        'status' => 'published',
        'created_by' => $creator->id,
    ]);

    DB::table('quiz_questions')->insert([
        'id' => (string) Str::uuid(),
        'quiz_id' => $quiz->id,
        'question_text' => 'Soal uji',
        'question_type' => 'essay',
        'points' => $points,
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $quiz;
}

function gbItem(CourseOffering $offering, string $name, float $weight, array $attributes = []): AssessmentItem
{
    return AssessmentItem::create($attributes + [
        'course_offering_id' => $offering->id,
        'name' => $name,
        'category' => 'midterm',
        'weight' => $weight,
        'max_score' => 100,
    ]);
}

function gbSubmission(Assignment $assignment, User $student, string $status, ?float $score = null): void
{
    DB::table('assignment_submissions')->insert([
        'id' => (string) Str::uuid(),
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => $status,
        'submitted_at' => now(),
        'score' => $score,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function gbAttempt(Quiz $quiz, User $student, int $number, string $status, ?float $score = null): void
{
    QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => $number,
        'started_at' => now()->subMinutes(10),
        'submitted_at' => now(),
        'score' => $score,
        'status' => $status,
    ]);
}

function gbBookUrl(CourseOffering $offering): string
{
    return "/api/v1/course-offerings/{$offering->id}/gradebook";
}

function gbScoresUrl(CourseOffering $offering, AssessmentItem $item): string
{
    return "/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}/scores";
}

it('menghitung nilai akhir berbobot dari tugas, kuis, dan nilai manual', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $assignment = gbAssignment($offering, $lecturer, 50);
    $quiz = gbQuiz($offering, $lecturer, 10);

    $assignmentItem = gbItem($offering, 'Tugas 1', 40, ['assignment_id' => $assignment->id, 'category' => 'assignment', 'max_score' => 50]);
    $quizItem = gbItem($offering, 'Kuis 1', 30, ['quiz_id' => $quiz->id, 'category' => 'quiz', 'max_score' => 10]);
    $manualItem = gbItem($offering, 'UTS', 30);

    gbSubmission($assignment, $student, 'graded', 40);
    gbAttempt($quiz, $student, 1, 'graded', 5);
    gbAttempt($quiz, $student, 2, 'graded', 8);
    gbAttempt($quiz, $student, 3, 'submitted');
    AssessmentScore::create(['assessment_item_id' => $manualItem->id, 'student_id' => $student->student->id, 'score' => 50]);

    $response = asAcademic($lecturer)->getJson(gbBookUrl($offering))->assertOk();
    $row = $response->json('data.rows.0');

    expect($row['final_score'])->toEqual(71)
        ->and($row['letter'])->toBe('B')
        ->and($row['grade_point'])->toEqual(3)
        ->and($row['missing_count'])->toBe(0)
        ->and($row['cells'][$assignmentItem->id]['percent'])->toEqual(80)
        ->and($row['cells'][$quizItem->id]['score'])->toEqual(8)
        ->and($row['cells'][$manualItem->id]['percent'])->toEqual(50);

    $response->assertJsonPath('meta.total_weight', 100)
        ->assertJsonPath('meta.is_complete', true)
        ->assertJsonPath('meta.student_count', 1);
});

it('menandai komponen belum ada dan belum dinilai sebagai 0 pada nilai akhir', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $absent = gbStudent($offering);
    $waiting = gbStudent($offering);
    $assignment = gbAssignment($offering, $lecturer, 100);
    $quiz = gbQuiz($offering, $lecturer, 10);
    $assignmentItem = gbItem($offering, 'Tugas 1', 50, ['assignment_id' => $assignment->id, 'category' => 'assignment']);
    $quizItem = gbItem($offering, 'Kuis 1', 50, ['quiz_id' => $quiz->id, 'category' => 'quiz', 'max_score' => 10]);

    gbSubmission($assignment, $waiting, 'submitted');
    gbAttempt($quiz, $waiting, 1, 'submitted');

    $rows = collect(asAcademic($lecturer)->getJson(gbBookUrl($offering))->assertOk()->json('data.rows'))->keyBy('student_id');

    $absentRow = $rows[$absent->student->id];
    $waitingRow = $rows[$waiting->student->id];

    expect($absentRow['cells'][$assignmentItem->id]['state'])->toBe('missing')
        ->and($absentRow['missing_count'])->toBe(2)
        ->and($absentRow['final_score'])->toEqual(0)
        ->and($absentRow['letter'])->toBe('E')
        ->and($waitingRow['cells'][$assignmentItem->id]['state'])->toBe('pending')
        ->and($waitingRow['cells'][$quizItem->id]['state'])->toBe('pending')
        ->and($waitingRow['pending_count'])->toBe(2);
});

it('hanya memuat peserta aktif dan selesai', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    gbStudent($offering, 'active');
    gbStudent($offering, 'completed');
    gbStudent($offering, 'dropped');
    gbItem($offering, 'UTS', 100);

    asAcademic($lecturer)->getJson(gbBookUrl($offering))
        ->assertOk()
        ->assertJsonCount(2, 'data.rows')
        ->assertJsonPath('meta.student_count', 2);
});

it('membatasi nilai akhir pada 100 meski nilai melebihi maksimum sumber', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $assignment = gbAssignment($offering, $lecturer, 50);
    gbItem($offering, 'Tugas 1', 100, ['assignment_id' => $assignment->id, 'category' => 'assignment', 'max_score' => 50]);
    gbSubmission($assignment, $student, 'graded', 60);

    $row = asAcademic($lecturer)->getJson(gbBookUrl($offering))->json('data.rows.0');

    expect($row['final_score'])->toEqual(100)->and($row['letter'])->toBe('A');
});

it('mengizinkan assistant melihat buku nilai', function () {
    $offering = gbOffering();
    gbLecturer($offering);
    $assistant = gbLecturer($offering, 'assistant');
    gbStudent($offering);
    gbItem($offering, 'UTS', 100);

    asAcademic($assistant)->getJson(gbBookUrl($offering))->assertOk()->assertJsonCount(1, 'data.rows');
});

it('menolak mahasiswa dan dosen yang tidak mengampu melihat buku nilai', function () {
    $offering = gbOffering();
    $student = gbStudent($offering);
    $stranger = gbLecturer(gbOffering());

    foreach ([$student, $stranger] as $user) {
        Auth::forgetGuards();
        asAcademic($user)->getJson(gbBookUrl($offering))->assertForbidden();
    }
});

it('menyimpan, memperbarui, dan menghapus nilai manual', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $first = gbStudent($offering);
    $second = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $first->student->id, 'score' => 85.5, 'feedback' => 'Baik'],
        ['student_id' => $second->student->id, 'score' => null],
    ]])->assertOk()->assertJsonPath('data.saved', 1)->assertJsonPath('data.cleared', 0);

    expect(AssessmentScore::count())->toBe(1)
        ->and(AssessmentScore::first()->score)->toBe(85.5)
        ->and(AssessmentScore::first()->graded_by)->toBe($lecturer->id);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $first->student->id, 'score' => 90],
        ['student_id' => $second->student->id, 'score' => 70],
    ]])->assertOk()->assertJsonPath('data.saved', 2);

    expect(AssessmentScore::count())->toBe(2)
        ->and(AssessmentScore::where('student_id', $first->student->id)->value('score'))->toBe(90.0);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $first->student->id, 'score' => null],
    ]])->assertOk()->assertJsonPath('data.cleared', 1);

    expect(AssessmentScore::count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'assessment_score.saved')->count())->toBe(3);
});

it('menolak nilai manual di atas maksimum atau negatif', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $item = gbItem($offering, 'Kuis Lisan', 20, ['max_score' => 50]);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $student->student->id, 'score' => 51],
    ]])->assertUnprocessable()->assertJsonValidationErrors('scores.0.score');

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $student->student->id, 'score' => -1],
    ]])->assertUnprocessable()->assertJsonValidationErrors('scores.0.score');

    expect(AssessmentScore::count())->toBe(0);
});

it('menolak nilai manual untuk mahasiswa yang bukan peserta aktif', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $dropped = gbStudent($offering, 'dropped');
    $outsider = makeStudentUser('210499999999');
    $item = gbItem($offering, 'UTS', 100);

    foreach ([$dropped, $outsider] as $student) {
        asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
            ['student_id' => $student->student->id, 'score' => 80],
        ]])->assertUnprocessable()->assertJsonValidationErrors('scores.0.student_id');
    }

    expect(AssessmentScore::count())->toBe(0);
});

it('menolak pengisian manual pada komponen dari tugas atau kuis', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $assignment = gbAssignment($offering, $lecturer, 100);
    $item = gbItem($offering, 'Tugas 1', 100, ['assignment_id' => $assignment->id, 'category' => 'assignment']);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $student->student->id, 'score' => 80],
    ]])->assertUnprocessable()->assertJsonValidationErrors('scores');
});

it('menolak assistant, dosen lain, dan mahasiswa mengisi nilai', function () {
    $offering = gbOffering();
    gbLecturer($offering);
    $assistant = gbLecturer($offering, 'assistant');
    $stranger = gbLecturer(gbOffering());
    $student = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);
    $payload = ['scores' => [['student_id' => $student->student->id, 'score' => 80]]];

    foreach ([$assistant, $stranger, $student] as $user) {
        Auth::forgetGuards();
        asAcademic($user)->putJson(gbScoresUrl($offering, $item), $payload)->assertForbidden();
    }

    expect(AssessmentScore::count())->toBe(0);
});

it('mengunci pengisian nilai setelah nilai akhir dipublikasikan', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);

    DB::table('final_grades')->insert([
        'id' => (string) Str::uuid(),
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'final_score' => 80,
        'letter_grade' => 'A',
        'grade_point' => 4,
        'status' => 'published',
        'published_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $item), ['scores' => [
        ['student_id' => $student->student->id, 'score' => 80],
    ]])->assertUnprocessable()->assertJsonValidationErrors('scores');
});

it('mengembalikan 404 bila komponen bukan milik kelas pada URL', function () {
    $offering = gbOffering();
    $other = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $foreignItem = gbItem($other, 'UTS', 100);

    asAcademic($lecturer)->putJson(gbScoresUrl($offering, $foreignItem), ['scores' => [
        ['student_id' => $student->student->id, 'score' => 80],
    ]])->assertNotFound();
});

it('menampilkan buku nilai dan lembar isian di web', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $student->student->id, 'score' => 77]);

    $this->actingAs($lecturer)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertSee('Buku nilai')
        ->assertSee('Unduh CSV')
        ->assertSee('77,00')
        ->assertSee('Isi nilai');

    $this->actingAs($lecturer)->get(route('my-classes.assessment-items.scores.edit', [$offering, $item]))
        ->assertOk()
        ->assertSee('Simpan nilai');
});

it('menyimpan nilai lewat lembar isian web', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);

    $this->actingAs($lecturer)->put(route('my-classes.assessment-items.scores.update', [$offering, $item]), [
        'scores' => [['student_id' => $student->student->id, 'score' => '65', 'feedback' => 'Cukup']],
    ])->assertRedirect()->assertSessionHas('status');

    expect(AssessmentScore::firstOrFail()->score)->toBe(65.0);
});

it('menyembunyikan tombol isi nilai bagi assistant dan menolak mahasiswa di web', function () {
    $offering = gbOffering();
    gbLecturer($offering);
    $assistant = gbLecturer($offering, 'assistant');
    $student = gbStudent($offering);
    gbItem($offering, 'UTS', 100);

    $this->actingAs($assistant)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertDontSee('Isi nilai');

    Auth::forgetGuards();
    $this->actingAs($student)->get(route('my-classes.gradebook.show', $offering))->assertForbidden();
});

it('mengunduh CSV buku nilai', function () {
    $offering = gbOffering();
    $lecturer = gbLecturer($offering);
    $student = gbStudent($offering);
    $item = gbItem($offering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $student->student->id, 'score' => 50]);

    $response = $this->actingAs($lecturer)->get(route('my-classes.gradebook.download', $offering))->assertOk();
    $content = $response->streamedContent();

    expect($response->headers->get('content-disposition'))->toContain('nilai-')
        ->and($response->headers->get('content-type'))->toContain('text/csv')
        ->and($content)->toStartWith("\xEF\xBB\xBF")
        ->and($content)->toContain($student->student->nim)
        ->and($content)->toContain('50,00');
});

it('tidak memiliki nama route ganda untuk buku nilai', function () {
    $names = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter(fn ($name) => $name !== null && (str_contains($name, 'gradebook') || str_contains($name, 'scores')));

    expect($names->count())->toBeGreaterThan(0)
        ->and($names->duplicates()->all())->toBe([]);
});
