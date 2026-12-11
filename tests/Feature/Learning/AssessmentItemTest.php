<?php

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Learning\AssignmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function gradingOffering(string $status = 'active', ?string $code = null): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2025/2026 Nilai '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => $code ?? 'GR'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Penilaian Uji '.$sequence,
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

function gradingLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0765'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function gradingAssignment(CourseOffering $offering, User $creator, float $maxScore = 50): Assignment
{
    $section = CourseSection::firstOrCreate(
        ['course_offering_id' => $offering->id, 'title' => 'Bagian Nilai'],
        ['position' => 1, 'is_published' => true],
    );

    return Assignment::create([
        'course_section_id' => $section->id,
        'title' => 'Tugas '.Str::random(4),
        'max_score' => $maxScore,
        'status' => 'published',
        'created_by' => $creator->id,
    ]);
}

function gradingQuiz(CourseOffering $offering, User $creator, float $points = 10): Quiz
{
    $section = CourseSection::firstOrCreate(
        ['course_offering_id' => $offering->id, 'title' => 'Bagian Nilai'],
        ['position' => 1, 'is_published' => true],
    );
    $quiz = Quiz::create([
        'course_section_id' => $section->id,
        'title' => 'Kuis '.Str::random(4),
        'duration_minutes' => 30,
        'status' => 'published',
        'created_by' => $creator->id,
    ]);

    if ($points > 0) {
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
    }

    return $quiz;
}

function gradingItemUrl(CourseOffering $offering, ?AssessmentItem $item = null): string
{
    return "/api/v1/course-offerings/{$offering->id}/assessment-items".($item ? "/{$item->id}" : '');
}

function gradingManualPayload(array $override = []): array
{
    return $override + ['name' => 'UTS', 'category' => 'midterm', 'weight' => 30, 'max_score' => 100];
}

it('mengizinkan dosen koordinator membuat komponen manual dan menampilkan ringkasan bobot', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())
        ->assertCreated()
        ->assertJsonPath('data.name', 'UTS')
        ->assertJsonPath('data.source.type', 'manual')
        ->assertJsonPath('data.weight', 30);

    asAcademic($lecturer)->getJson(gradingItemUrl($offering))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total_weight', 30)
        ->assertJsonPath('meta.remaining_weight', 70)
        ->assertJsonPath('meta.is_complete', false);

    expect(DB::table('audit_logs')->where('action', 'assessment_item.created')->count())->toBe(1);
});

it('menolak total bobot lebih dari 100 persen', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['weight' => 70]))->assertCreated();
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'UAS', 'category' => 'final', 'weight' => 40]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('weight');

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'UAS', 'category' => 'final', 'weight' => 30]))
        ->assertCreated();

    asAcademic($lecturer)->getJson(gradingItemUrl($offering))
        ->assertJsonPath('meta.is_complete', true);
});

it('menolak nama komponen ganda dalam satu kelas', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())->assertCreated();
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'uts', 'weight' => 10]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('mengambil kategori dan nilai maksimum dari tugas sumber', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $assignment = gradingAssignment($offering, $lecturer, 50);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), [
        'name' => 'Tugas 1',
        'weight' => 20,
        'assignment_id' => $assignment->id,
        'category' => 'final',
        'max_score' => 999,
    ])->assertCreated()
        ->assertJsonPath('data.category', 'assignment')
        ->assertJsonPath('data.max_score', 50)
        ->assertJsonPath('data.source.type', 'assignment');
});

it('mengambil nilai maksimum kuis dari total poin soal', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $quiz = gradingQuiz($offering, $lecturer, 25);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), [
        'name' => 'Kuis 1',
        'weight' => 15,
        'quiz_id' => $quiz->id,
    ])->assertCreated()
        ->assertJsonPath('data.category', 'quiz')
        ->assertJsonPath('data.max_score', 25);
});

it('menolak kuis tanpa soal bernilai sebagai sumber', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $quiz = gradingQuiz($offering, $lecturer, 0);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'Kuis 0', 'weight' => 10, 'quiz_id' => $quiz->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quiz_id');
});

it('menolak sumber ganda dan sumber yang sudah dipakai', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $assignment = gradingAssignment($offering, $lecturer);
    $quiz = gradingQuiz($offering, $lecturer);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), [
        'name' => 'Gabungan', 'weight' => 10, 'assignment_id' => $assignment->id, 'quiz_id' => $quiz->id,
    ])->assertUnprocessable();

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'T1', 'weight' => 10, 'assignment_id' => $assignment->id])
        ->assertCreated();
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'T1 lagi', 'weight' => 10, 'assignment_id' => $assignment->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assignment_id');
});

it('menolak sumber dari kelas lain', function () {
    $offering = gradingOffering();
    $other = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $foreignAssignment = gradingAssignment($other, gradingLecturer($other));

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'Asing', 'weight' => 10, 'assignment_id' => $foreignAssignment->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assignment_id');
});

it('menampilkan sumber yang belum terpakai', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $used = gradingAssignment($offering, $lecturer, 40);
    $free = gradingAssignment($offering, $lecturer, 60);
    gradingQuiz($offering, $lecturer, 5);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'Terpakai', 'weight' => 10, 'assignment_id' => $used->id])->assertCreated();

    $response = asAcademic($lecturer)->getJson(gradingItemUrl($offering).'/sources')->assertOk();

    expect(collect($response->json('data.assignments'))->pluck('id')->all())->toBe([$free->id])
        ->and($response->json('data.quizzes.0.max_score'))->toEqual(5);
});

it('mengubah nama dan bobot, tetapi tidak sumber', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $assignment = gradingAssignment($offering, $lecturer);

    $id = asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'T1', 'weight' => 20, 'assignment_id' => $assignment->id])
        ->json('data.id');
    $item = AssessmentItem::findOrFail($id);

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, $item), ['name' => 'Tugas Pertama', 'weight' => 25])
        ->assertOk()
        ->assertJsonPath('data.name', 'Tugas Pertama')
        ->assertJsonPath('data.weight', 25);

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, $item), ['assignment_id' => (string) Str::uuid()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assignment_id');

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, $item), ['max_score' => 10])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
});

it('memeriksa total bobot saat mengubah komponen', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['weight' => 60]))->assertCreated();
    $second = asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'UAS', 'weight' => 30]))
        ->json('data.id');

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, AssessmentItem::findOrFail($second)), ['weight' => 45])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('weight');
});

it('mengizinkan assistant melihat komponen', function () {
    $offering = gradingOffering();
    gradingLecturer($offering);
    $assistant = gradingLecturer($offering, 'assistant');
    AssessmentItem::create(['course_offering_id' => $offering->id, 'name' => 'UTS', 'category' => 'midterm', 'weight' => 30, 'max_score' => 100]);

    asAcademic($assistant)->getJson(gradingItemUrl($offering))->assertOk()->assertJsonCount(1, 'data');
});

it('menolak assistant mengelola komponen', function () {
    $offering = gradingOffering();
    gradingLecturer($offering);
    $assistant = gradingLecturer($offering, 'assistant');

    asAcademic($assistant)->postJson(gradingItemUrl($offering), gradingManualPayload())->assertForbidden();

    expect(AssessmentItem::count())->toBe(0);
});

it('menolak dosen yang tidak mengampu, mahasiswa, dan admin prodi lain', function () {
    $offering = gradingOffering();
    $stranger = gradingLecturer(gradingOffering());
    $student = makeStudentUser();
    $student->assignRole('mahasiswa');
    $otherAdmin = makeAdminProdi(otherProgram(), 'admin.lain@trunojoyo.ac.id');

    foreach ([$stranger, $student, $otherAdmin] as $user) {
        Auth::forgetGuards();
        asAcademic($user)->getJson(gradingItemUrl($offering))->assertForbidden();
        asAcademic($user)->postJson(gradingItemUrl($offering), gradingManualPayload())->assertForbidden();
    }
});

it('mengizinkan Admin Prodi sendiri dan Super Admin mengelola komponen', function () {
    $offering = gradingOffering();

    asAcademic(makeAdminProdi(studyProgram()))->postJson(gradingItemUrl($offering), gradingManualPayload())->assertCreated();
    Auth::forgetGuards();
    asAcademic(makeSuperAdmin())->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'UAS', 'category' => 'final', 'weight' => 20]))
        ->assertCreated();
});

it('menolak pengelolaan komponen pada kelas draf', function () {
    $offering = gradingOffering('draft');
    $lecturer = gradingLecturer($offering);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())->assertForbidden();
});

it('menghapus komponen tanpa nilai dan mencatat audit', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $id = asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())->json('data.id');

    asAcademic($lecturer)->deleteJson(gradingItemUrl($offering, AssessmentItem::findOrFail($id)))->assertNoContent();

    expect(AssessmentItem::count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', 'assessment_item.deleted')->count())->toBe(1);
});

it('menolak menghapus komponen yang sudah memiliki nilai', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $student = makeStudentUser();
    $id = asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())->json('data.id');

    DB::table('assessment_scores')->insert([
        'id' => (string) Str::uuid(),
        'assessment_item_id' => $id,
        'student_id' => $student->student->id,
        'score' => 80,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    asAcademic($lecturer)->deleteJson(gradingItemUrl($offering, AssessmentItem::findOrFail($id)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assessment_item');
});

it('mengunci komponen setelah nilai akhir dipublikasikan', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $student = makeStudentUser();
    $id = asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload())->json('data.id');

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

    $item = AssessmentItem::findOrFail($id);

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, $item), ['weight' => 20])
        ->assertUnprocessable()->assertJsonValidationErrors('assessment_item');
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), gradingManualPayload(['name' => 'Baru', 'weight' => 10]))
        ->assertUnprocessable()->assertJsonValidationErrors('assessment_item');
    asAcademic($lecturer)->deleteJson(gradingItemUrl($offering, $item))
        ->assertUnprocessable()->assertJsonValidationErrors('assessment_item');
});

it('mengembalikan 404 bila komponen bukan milik kelas pada URL', function () {
    $offering = gradingOffering();
    $other = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $otherLecturer = gradingLecturer($other);
    $id = asAcademic($otherLecturer)->postJson(gradingItemUrl($other), gradingManualPayload())->json('data.id');
    Auth::forgetGuards();

    asAcademic($lecturer)->putJson(gradingItemUrl($offering, AssessmentItem::findOrFail($id)), ['weight' => 10])->assertNotFound();
});

it('mencegah tugas dan kuis yang menjadi sumber komponen dihapus', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $assignment = gradingAssignment($offering, $lecturer);
    $quiz = gradingQuiz($offering, $lecturer);

    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'T1', 'weight' => 10, 'assignment_id' => $assignment->id])->assertCreated();
    asAcademic($lecturer)->postJson(gradingItemUrl($offering), ['name' => 'K1', 'weight' => 10, 'quiz_id' => $quiz->id])->assertCreated();

    expect(fn () => app(AssignmentService::class)->delete($assignment, $lecturer))->toThrow(ValidationException::class);
    expect(Assignment::find($assignment->id))->not->toBeNull();

    asAcademic($lecturer)->deleteJson("/api/v1/quizzes/{$quiz->id}")->assertUnprocessable();
    expect(Quiz::find($quiz->id))->not->toBeNull();
});

it('menampilkan halaman komponen penilaian bagi dosen koordinator', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    gradingAssignment($offering, $lecturer);

    $this->actingAs($lecturer)->get(route('my-classes.assessment-items.index', $offering))
        ->assertOk()
        ->assertSee('Komponen penilaian')
        ->assertSee('Tambah komponen');
});

it('menyembunyikan formulir pada halaman untuk assistant dan menolak mahasiswa', function () {
    $offering = gradingOffering();
    $assistant = gradingLecturer($offering, 'assistant');
    $student = makeStudentUser();
    $student->assignRole('mahasiswa');

    $this->actingAs($assistant)->get(route('my-classes.assessment-items.index', $offering))
        ->assertOk()
        ->assertDontSee('Tambah komponen')
        ->assertSee('tidak dapat mengubahnya');

    $this->actingAs($student)->get(route('my-classes.assessment-items.index', $offering))->assertForbidden();
});

it('mengelola komponen lewat halaman web', function () {
    $offering = gradingOffering();
    $lecturer = gradingLecturer($offering);
    $assignment = gradingAssignment($offering, $lecturer, 80);

    $this->actingAs($lecturer)->post(route('my-classes.assessment-items.store', $offering), [
        'name' => 'Tugas 1',
        'weight' => '25',
        'source' => 'assignment:'.$assignment->id,
        'category' => 'other',
        'max_score' => '100',
    ])->assertRedirect()->assertSessionHas('status');

    $item = AssessmentItem::firstOrFail();
    expect($item->assignment_id)->toBe($assignment->id)
        ->and($item->category)->toBe('assignment')
        ->and($item->max_score)->toBe(80.0);

    $this->actingAs($lecturer)->put(route('my-classes.assessment-items.update', [$offering, $item]), [
        'name' => 'Tugas Satu',
        'weight' => '30',
    ])->assertRedirect()->assertSessionHas('status');

    expect($item->refresh()->name)->toBe('Tugas Satu')->and($item->weight)->toBe(30.0);

    $this->actingAs($lecturer)->delete(route('my-classes.assessment-items.destroy', [$offering, $item]))
        ->assertRedirect()->assertSessionHas('status');

    expect(AssessmentItem::count())->toBe(0);
});

it('tidak memiliki nama route ganda untuk fitur nilai', function () {
    $names = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter(fn ($name) => $name !== null && (str_contains($name, 'assessment-items') || str_contains($name, 'grade-scale')));

    expect($names->count())->toBeGreaterThan(0)
        ->and($names->duplicates()->all())->toBe([]);
});

