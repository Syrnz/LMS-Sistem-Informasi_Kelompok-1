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
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function fgOffering(string $status = 'active', int $credits = 3): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2026/2027 FG '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'FG'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Mata Kuliah Nilai Akhir '.$sequence,
        'credits' => $credits,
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

function fgLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0777'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function fgLecturerRole(CourseOffering $offering, string $role, string $accountRole = 'dosen'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0778'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole($accountRole);
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function fgStudent(CourseOffering $offering, string $status = 'active', string $fullName = 'Mahasiswa Nilai Akhir'): User
{
    static $sequence = 0;
    $sequence++;
    $nim = '3104'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    $account = User::factory()->create([
        'email' => "fg{$nim}@student.kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $account->assignRole('mahasiswa');
    Student::create([
        'user_id' => $account->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => $fullName,
        'entry_year' => 2021,
    ]);
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $account->student->id,
        'enrolled_at' => now(),
        'status' => $status,
    ]);

    return $account;
}

function fgOutsider(): User
{
    static $sequence = 0;
    $sequence++;
    $nim = '3105'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    $account = User::factory()->create([
        'email' => "fgout{$nim}@student.kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $account->assignRole('mahasiswa');
    Student::create([
        'user_id' => $account->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => 'Mahasiswa Luar',
        'entry_year' => 2021,
    ]);

    return $account;
}

function fgEnroll(CourseOffering $offering, User $student, string $status = 'active'): void
{
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'enrolled_at' => now(),
        'status' => $status,
    ]);
}

function fgItem(CourseOffering $offering, string $name = 'UTS', float $weight = 100, array $attributes = []): AssessmentItem
{
    return AssessmentItem::create($attributes + [
        'course_offering_id' => $offering->id,
        'name' => $name,
        'category' => 'midterm',
        'weight' => $weight,
        'max_score' => 100,
    ]);
}

function fgSection(CourseOffering $offering): CourseSection
{
    return CourseSection::firstOrCreate(
        ['course_offering_id' => $offering->id, 'title' => 'Bagian Nilai Akhir'],
        ['position' => 1, 'is_published' => true],
    );
}

function fgAssignment(CourseOffering $offering, User $creator, float $maxScore = 100): Assignment
{
    return Assignment::create([
        'course_section_id' => fgSection($offering)->id,
        'title' => 'Tugas '.Str::random(4),
        'max_score' => $maxScore,
        'status' => 'published',
        'created_by' => $creator->id,
    ]);
}

function fgQuiz(CourseOffering $offering, User $creator, float $points = 10): Quiz
{
    $quiz = Quiz::create([
        'course_section_id' => fgSection($offering)->id,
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

function fgSubmission(Assignment $assignment, User $student, string $status, ?float $score = null): void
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

function fgAttempt(Quiz $quiz, User $student, int $number, string $status, ?float $score = null): void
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

function fgOverviewUrl(CourseOffering $offering): string
{
    return "/api/v1/course-offerings/{$offering->id}/final-grades";
}

function fgPublishUrl(CourseOffering $offering): string
{
    return "/api/v1/course-offerings/{$offering->id}/final-grades/publish";
}

function fgUnpublishUrl(CourseOffering $offering): string
{
    return "/api/v1/course-offerings/{$offering->id}/final-grades/unpublish";
}

function fgMineUrl(): string
{
    return '/api/v1/me/final-grades';
}

function fgStudentOfferingUrl(CourseOffering $offering): string
{
    return "/api/v1/me/course-offerings/{$offering->id}/final-grade";
}

it('menyimpan satu baris nilai akhir per mahasiswa aktif dan selesai', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $active = fgStudent($offering, 'active');
    $completed = fgStudent($offering, 'completed');
    $dropped = fgStudent($offering, 'dropped');
    $item = fgItem($offering, 'UTS', 100);

    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $active->student->id, 'score' => 80]);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $completed->student->id, 'score' => 70]);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])
        ->assertOk()
        ->assertJsonPath('data.student_count', 2)
        ->assertJsonPath('data.status', 'published');

    $rows = DB::table('final_grades')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->where('student_id', $dropped->student->id))->toHaveCount(0);

    $activeRow = $rows->firstWhere('student_id', $active->student->id);
    $completedRow = $rows->firstWhere('student_id', $completed->student->id);

    expect((float) $activeRow->final_score)->toBe(80.0)
        ->and($activeRow->letter_grade)->toBe('A')
        ->and((float) $activeRow->grade_point)->toBe(4.0)
        ->and($activeRow->status)->toBe('published')
        ->and($activeRow->published_by)->toBe($coordinator->id)
        ->and($activeRow->published_at)->not->toBeNull()
        ->and((float) $completedRow->final_score)->toBe(70.0)
        ->and($completedRow->letter_grade)->toBe('B');
});

it('menolak publikasi karena bobot tidak lengkap, tanpa komponen, tanpa mahasiswa, dan sudah terbit', function () {
    $incomplete = fgOffering();
    $coordinator = fgLecturer($incomplete);
    fgStudent($incomplete);
    fgItem($incomplete, 'UTS', 60);

    asAcademic($coordinator)->postJson(fgPublishUrl($incomplete), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('final_grades');

    $noItems = fgOffering();
    $lecturerB = fgLecturer($noItems);
    fgStudent($noItems);

    Auth::forgetGuards();
    asAcademic($lecturerB)->postJson(fgPublishUrl($noItems), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('final_grades');

    $noStudents = fgOffering();
    $lecturerC = fgLecturer($noStudents);
    fgItem($noStudents, 'UTS', 100);

    Auth::forgetGuards();
    asAcademic($lecturerC)->postJson(fgPublishUrl($noStudents), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('final_grades');

    $published = fgOffering();
    $lecturerD = fgLecturer($published);
    fgStudent($published);
    fgItem($published, 'UTS', 100);

    Auth::forgetGuards();
    asAcademic($lecturerD)->postJson(fgPublishUrl($published), [])->assertOk();

    asAcademic($lecturerD)->postJson(fgPublishUrl($published), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('final_grades');

    $draft = fgOffering('draft');
    $lecturerE = fgLecturer($draft);
    fgStudent($draft);
    fgItem($draft, 'UTS', 100);

    Auth::forgetGuards();
    asAcademic($lecturerE)->postJson(fgPublishUrl($draft), [])->assertForbidden();

    expect(DB::table('final_grades')->count())->toBe(1);
});

it('menolak publikasi saat ada sel menunggu penilaian kecuali dikonfirmasi', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering);
    $assignment = fgAssignment($offering, $coordinator, 100);
    fgItem($offering, 'Tugas 1', 100, ['assignment_id' => $assignment->id, 'category' => 'assignment', 'max_score' => 100]);

    fgSubmission($assignment, $student, 'submitted');

    $response = asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('final_grades');

    $message = $response->json('errors.final_grades.0');
    expect($message)->toContain('1 mahasiswa')->toContain('1 sel');

    expect(DB::table('final_grades')->count())->toBe(0);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), ['confirm_incomplete' => true])
        ->assertOk()
        ->assertJsonPath('data.student_count', 1);

    expect(DB::table('final_grades')->count())->toBe(1);
});

it('menerapkan matriks akses publikasi, pencabutan, dan panel nilai akhir', function () {
    $superAdmin = makeSuperAdmin();
    $ownAdmin = makeAdminProdi(studyProgram());

    $makeReady = function (): array {
        $offering = fgOffering();
        $coordinator = fgLecturer($offering);
        fgStudent($offering);
        fgItem($offering, 'UTS', 100);

        return [$offering, $coordinator];
    };

    [$coordinatorOffering, $coordinator] = $makeReady();
    asAcademic($coordinator)->postJson(fgPublishUrl($coordinatorOffering), [])->assertOk();

    [$superOffering] = $makeReady();
    Auth::forgetGuards();
    asAcademic($superAdmin)->postJson(fgPublishUrl($superOffering), [])->assertOk();

    [$adminOffering] = $makeReady();
    Auth::forgetGuards();
    asAcademic($ownAdmin)->postJson(fgPublishUrl($adminOffering), [])->assertOk();

    $forbidden = function (User $actor, CourseOffering $offering): void {
        Auth::forgetGuards();
        asAcademic($actor)->postJson(fgPublishUrl($offering), [])->assertForbidden();
        Auth::forgetGuards();
        asAcademic($actor)->postJson(fgUnpublishUrl($offering), ['reason' => 'Revisi nilai yang salah input'])->assertForbidden();
    };

    [$fOffering, $fCoordinator] = $makeReady();
    asAcademic($fCoordinator)->postJson(fgPublishUrl($fOffering), [])->assertOk();

    $plainLecturer = fgLecturer($fOffering, 'lecturer');
    $assistant = fgLecturer($fOffering, 'assistant');
    $kaprodi = fgLecturerRole($fOffering, 'coordinator', 'kaprodi');
    $stranger = fgLecturer(fgOffering());
    $otherAdmin = makeAdminProdi(otherProgram(), 'admin.fg@trunojoyo.ac.id');
    $student = fgStudent($fOffering);

    foreach ([$plainLecturer, $assistant, $kaprodi, $stranger, $otherAdmin, $student] as $actor) {
        $forbidden($actor, $fOffering);
    }

    Auth::forgetGuards();
    asAcademic($plainLecturer)->getJson(fgOverviewUrl($fOffering))->assertOk();
    Auth::forgetGuards();
    asAcademic($assistant)->getJson(fgOverviewUrl($fOffering))->assertOk();
    Auth::forgetGuards();
    asAcademic($student)->getJson(fgOverviewUrl($fOffering))->assertForbidden();
    Auth::forgetGuards();
    asAcademic($stranger)->getJson(fgOverviewUrl($fOffering))->assertForbidden();
    Auth::forgetGuards();
    asAcademic($otherAdmin)->getJson(fgOverviewUrl($fOffering))->assertForbidden();
});

it('tetap mengunci komponen dan nilai manual setelah nilai akhir dipublikasikan', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering);
    $item = fgItem($offering, 'UTS', 100);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    asAcademic($coordinator)->putJson("/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}", ['weight' => 90])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assessment_item');

    asAcademic($coordinator)->deleteJson("/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('assessment_item');

    asAcademic($coordinator)->putJson("/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}/scores", [
        'scores' => [['student_id' => $student->student->id, 'score' => 80]],
    ])->assertUnprocessable()->assertJsonValidationErrors('scores');
});

it('mencabut publikasi dengan alasan, membuka kunci, dan membuat snapshot baru saat terbit ulang', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering);
    $item = fgItem($offering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $student->student->id, 'score' => 80]);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    asAcademic($coordinator)->postJson(fgUnpublishUrl($offering), ['reason' => 'pendek'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    asAcademic($coordinator)->postJson(fgUnpublishUrl($offering), ['reason' => 'Revisi nilai karena ada kesalahan input'])
        ->assertOk()
        ->assertJsonPath('data.status', 'not_published');

    $row = DB::table('final_grades')->first();
    expect($row->status)->toBe('draft')
        ->and($row->published_at)->toBeNull()
        ->and($row->published_by)->toBeNull()
        ->and((float) $row->final_score)->toBe(80.0);

    Auth::forgetGuards();
    asAcademic($student)->getJson(fgStudentOfferingUrl($offering))->assertNotFound();

    Auth::forgetGuards();
    asAcademic($coordinator)->putJson("/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}", ['weight' => 90])
        ->assertOk();

    asAcademic($coordinator)->putJson("/api/v1/course-offerings/{$offering->id}/assessment-items/{$item->id}", ['weight' => 100])
        ->assertOk();

    AssessmentScore::query()->where('assessment_item_id', $item->id)->update(['score' => 70]);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    expect((float) DB::table('final_grades')->first()->final_score)->toBe(70.0);

    $audit = DB::table('audit_logs')->where('action', 'final_grade.unpublished')->first();
    expect($audit)->not->toBeNull()
        ->and(json_decode($audit->new_values, true)['reason'])->toBe('Revisi nilai karena ada kesalahan input');
});

it('menyimpan snapshot sehingga perubahan nilai tugas tidak mengubah nilai akhir terbit', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering);
    $assignment = fgAssignment($offering, $coordinator, 100);
    fgItem($offering, 'Tugas 1', 100, ['assignment_id' => $assignment->id, 'category' => 'assignment', 'max_score' => 100]);

    fgSubmission($assignment, $student, 'graded', 80);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    expect((float) DB::table('final_grades')->first()->final_score)->toBe(80.0);

    DB::table('assignment_submissions')->where('assignment_id', $assignment->id)->update(['score' => 90]);

    expect((float) DB::table('final_grades')->first()->final_score)->toBe(80.0);

    $overview = asAcademic($coordinator)->getJson(fgOverviewUrl($offering))->assertOk()->json('data');
    $differences = collect($overview['differences']);

    expect($differences)->toHaveCount(1)
        ->and($differences->first()['student_id'])->toBe($student->student->id)
        ->and($differences->first()['snapshot_score'])->toEqual(80)
        ->and($differences->first()['current_score'])->toEqual(90);
});

it('menampilkan nilai mahasiswa sendiri beserta rincian komponen dan IP/IPK sementara', function () {
    $first = fgOffering('active', 3);
    $firstCoordinator = fgLecturer($first);
    $student = fgStudent($first);
    $firstItem = fgItem($first, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $firstItem->id, 'student_id' => $student->student->id, 'score' => 80]);

    $second = fgOffering('active', 2);
    $secondCoordinator = fgLecturer($second);
    fgEnroll($second, $student);
    $secondItem = fgItem($second, 'UAS', 100);
    AssessmentScore::create(['assessment_item_id' => $secondItem->id, 'student_id' => $student->student->id, 'score' => 70]);

    $draft = fgOffering('active', 4);
    fgLecturer($draft);
    fgEnroll($draft, $student);
    $draftItem = fgItem($draft, 'UTS Draft', 100);
    AssessmentScore::create(['assessment_item_id' => $draftItem->id, 'student_id' => $student->student->id, 'score' => 90]);

    $otherOffering = fgOffering('active', 3);
    $otherCoordinator = fgLecturer($otherOffering);
    $otherStudent = fgStudent($otherOffering);
    $otherItem = fgItem($otherOffering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $otherItem->id, 'student_id' => $otherStudent->student->id, 'score' => 90]);

    asAcademic($firstCoordinator)->postJson(fgPublishUrl($first), [])->assertOk();
    Auth::forgetGuards();
    asAcademic($secondCoordinator)->postJson(fgPublishUrl($second), [])->assertOk();
    Auth::forgetGuards();
    asAcademic($otherCoordinator)->postJson(fgPublishUrl($otherOffering), [])->assertOk();

    Auth::forgetGuards();
    $list = asAcademic($student)->getJson(fgMineUrl())->assertOk()->json('data');

    expect($list['has_grades'])->toBeTrue()
        ->and($list['cumulative']['ipk'])->toEqual(3.6)
        ->and($list['cumulative']['total_credits'])->toBe(5);

    $semesters = collect($list['semesters']);
    $creditsBySemester = $semesters->pluck('total_credits')->sort()->values()->all();
    $ips = $semesters->pluck('ip')->sort()->values()->all();

    expect($semesters)->toHaveCount(2)
        ->and($creditsBySemester)->toBe([2, 3])
        ->and($ips)->toEqual([3.0, 4.0]);

    $courses = $semesters->flatMap(fn ($semester) => collect($semester['courses'])->pluck('course_code'))->all();
    expect($courses)->toHaveCount(2)
        ->and($courses)->not->toContain(CourseOffering::findOrFail($draft->id)->course->code)
        ->and($courses)->not->toContain(CourseOffering::findOrFail($otherOffering->id)->course->code);

    $detail = asAcademic($student)->getJson(fgStudentOfferingUrl($first))->assertOk()->json('data');

    expect($detail['published'])->toBeTrue()
        ->and($detail['final']['final_score'])->toEqual(80)
        ->and($detail['final']['letter'])->toBe('A')
        ->and($detail['final']['grade_point'])->toEqual(4)
        ->and($detail['components'])->toHaveCount(1)
        ->and($detail['components'][0]['name'])->toBe('UTS')
        ->and($detail['components'][0]['weight'])->toEqual(100)
        ->and($detail['components'][0]['score'])->toEqual(80)
        ->and($detail['components'][0]['max_score'])->toEqual(100)
        ->and($detail['components'][0]['percent'])->toEqual(80);
});

it('menolak mahasiswa yang tidak terdaftar melihat nilai akhir kelas', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    fgStudent($offering);
    fgItem($offering, 'UTS', 100);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    $outsider = fgOutsider();
    Auth::forgetGuards();
    $status = asAcademic($outsider)->getJson(fgStudentOfferingUrl($offering))->status();

    expect($status)->toBeIn([403, 404]);
});

it('mengekspor CSV nilai akhir snapshot dan menetralkan sel berbahaya', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering, 'active', '=SUM(1,1)');
    $item = fgItem($offering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $student->student->id, 'score' => 80]);

    asAcademic($coordinator)->getJson(route('my-classes.final-grades.download', $offering))->assertUnprocessable();

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    $response = $this->actingAs($coordinator)->get(route('my-classes.final-grades.download', $offering))->assertOk();
    $content = $response->streamedContent();

    expect($response->headers->get('content-disposition'))->toContain('nilai-akhir')
        ->and($content)->toStartWith("\xEF\xBB\xBF")
        ->and($content)->toContain($student->student->nim)
        ->and($content)->toContain('80,00')
        ->and($content)->toContain('A')
        ->and($content)->toContain("'=SUM(1,1)");

    Auth::forgetGuards();
    $assistant = fgLecturer($offering, 'assistant');
    $this->actingAs($assistant)->get(route('my-classes.final-grades.download', $offering))->assertOk();

    Auth::forgetGuards();
    $this->actingAs($student)->get(route('my-classes.final-grades.download', $offering))->assertForbidden();
});

it('menampilkan panel publikasi untuk pengelola dan hanya status untuk dosen biasa', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $lecturer = fgLecturer($offering, 'lecturer');
    $assistant = fgLecturer($offering, 'assistant');
    fgStudent($offering);
    fgItem($offering, 'UTS', 100);

    asAcademic($coordinator)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertSee('Publikasikan nilai akhir');

    Auth::forgetGuards();
    $this->actingAs($lecturer)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertDontSee('Publikasikan nilai akhir');

    Auth::forgetGuards();
    $this->actingAs($assistant)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertDontSee('Publikasikan nilai akhir');

    Auth::forgetGuards();
    $admin = makeAdminProdi(studyProgram());
    asAcademic($admin)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertSee('Publikasikan nilai akhir');

    Auth::forgetGuards();
    $superAdmin = makeSuperAdmin();
    asAcademic($superAdmin)->get(route('my-classes.gradebook.show', $offering))
        ->assertOk()
        ->assertSee('Publikasikan nilai akhir');
});

it('menampilkan nilai akhir pada kelas mahasiswa dan halaman /nilai', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    $student = fgStudent($offering);
    $item = fgItem($offering, 'UTS', 100);
    AssessmentScore::create(['assessment_item_id' => $item->id, 'student_id' => $student->student->id, 'score' => 80]);

    $this->actingAs($student)->get(route('my-classes.show', $offering))
        ->assertOk()
        ->assertSee('Belum dipublikasikan oleh dosen');

    Auth::forgetGuards();
    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    Auth::forgetGuards();
    $this->actingAs($student)->get(route('my-classes.show', $offering))
        ->assertOk()
        ->assertSee('Nilai akhir')
        ->assertSee('80,00')
        ->assertDontSee('Belum dipublikasikan oleh dosen');

    Auth::forgetGuards();
    $this->actingAs($student)->get('/nilai')
        ->assertOk()
        ->assertSee('IP Sementara')
        ->assertSee('IPK Sementara')
        ->assertSee('Mata Kuliah Nilai Akhir');
});

it('tidak memiliki nama route ganda dan method controller yang hilang untuk nilai akhir', function () {
    $routes = collect(Route::getRoutes())
        ->filter(fn (RoutingRoute $route) => str_contains(strtolower($route->uri()), 'final-grade')
            || str_contains(strtolower($route->uri()), 'nilai-akhir')
            || $route->uri() === 'nilai')
        ->values();

    $duplicateNames = $routes
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->filter()
        ->duplicates()
        ->values();

    $invalidActions = $routes
        ->filter(fn (RoutingRoute $route) => $route->getControllerClass() !== null
            && (! class_exists($route->getControllerClass())
                || ! method_exists($route->getControllerClass(), $route->getActionMethod())))
        ->map(fn (RoutingRoute $route) => $route->uri().' -> '.$route->getActionName())
        ->values();

    expect($routes)->not->toBeEmpty()
        ->and($duplicateNames)->toBeEmpty()
        ->and($invalidActions)->toBeEmpty();
});

it('mencatat audit log publikasi beserta jumlah mahasiswa', function () {
    $offering = fgOffering();
    $coordinator = fgLecturer($offering);
    fgStudent($offering);
    fgStudent($offering);
    fgItem($offering, 'UTS', 100);

    asAcademic($coordinator)->postJson(fgPublishUrl($offering), [])->assertOk();

    $audit = DB::table('audit_logs')->where('action', 'final_grade.published')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->module)->toBe('academic')
        ->and(json_decode($audit->new_values, true)['student_count'])->toBe(2)
        ->and(json_decode($audit->new_values, true)['status'])->toBe('published');
});
