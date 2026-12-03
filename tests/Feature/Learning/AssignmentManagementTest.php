<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Services\Learning\AssignmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

function assignmentTestOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Assignment '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'AS'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Tugas Uji '.$sequence,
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

function assignmentTestLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0798'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $lecturer;
}

function assignmentTestSection(CourseOffering $offering, bool $published = true): CourseSection
{
    return CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Tugas',
        'position' => 1,
        'is_published' => $published,
    ]);
}

function assignmentTestPayload(CourseSection $section, array $overrides = []): array
{
    return array_replace([
        'course_section_id' => $section->id,
        'title' => 'Tugas Pemrograman',
        'description' => 'Kerjakan dengan teliti.',
        'submission_type' => 'both',
        'max_score' => 100,
        'max_attempts' => 2,
        'due_at' => '2026-12-10T23:59',
        'close_at' => '2026-12-12T23:59',
    ], $overrides);
}

it('creates and publishes assignments through the api and permits clearing an optional deadline', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $base = "/api/v1/course-offerings/{$offering->id}/assignments";

    $response = asAcademic($lecturer)->postJson($base, assignmentTestPayload($section))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.allow_late_submission', true);
    $id = $response->json('data.id');

    asAcademic($lecturer)->postJson("/api/v1/assignments/{$id}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');
    asAcademic($lecturer)->putJson("/api/v1/assignments/{$id}", [
        'due_at' => null,
        'close_at' => null,
    ])->assertOk()->assertJsonPath('data.due_at', null)
        ->assertJsonPath('data.close_at', null);

    expect(DB::table('audit_logs')->whereIn('action', ['assignment.created', 'assignment.published', 'assignment.updated'])->count())
        ->toBe(3);
});

it('rejects invalid assignment deadlines', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $base = "/api/v1/course-offerings/{$offering->id}/assignments";

    asAcademic($lecturer)->postJson($base, assignmentTestPayload($section, [
        'due_at' => '2026-12-12T23:59',
        'close_at' => '2026-12-12T23:59',
    ]))->assertUnprocessable()->assertJsonValidationErrors('close_at');

    expect(Assignment::count())->toBe(0);
});

it('denies assignment management by teaching assistants', function () {
    $offering = assignmentTestOffering();
    $assistant = assignmentTestLecturer($offering, 'assistant');
    $section = assignmentTestSection($offering);

    asAcademic($assistant)->postJson(
        "/api/v1/course-offerings/{$offering->id}/assignments",
        assignmentTestPayload($section),
    )->assertForbidden();

    expect(Assignment::count())->toBe(0);
});

it('denies a lecturer from managing assignments in another class', function () {
    $offering = assignmentTestOffering();
    $otherOffering = assignmentTestOffering();
    $owner = assignmentTestLecturer($offering);
    $otherLecturer = assignmentTestLecturer($otherOffering);
    $section = assignmentTestSection($offering);
    $assignment = Assignment::create([
        ...assignmentTestPayload($section),
        'allow_late_submission' => true,
        'status' => 'draft',
        'created_by' => $owner->id,
    ]);

    asAcademic($otherLecturer)->putJson("/api/v1/assignments/{$assignment->id}", [
        'title' => 'Perubahan tanpa izin',
    ])->assertForbidden();

    expect($assignment->fresh()->title)->toBe('Tugas Pemrograman');
});

it('rejects assignment management for completed or cancelled classes', function (string $status) {
    $offering = assignmentTestOffering($status);
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);

    asAcademic($lecturer)->postJson(
        "/api/v1/course-offerings/{$offering->id}/assignments",
        assignmentTestPayload($section),
    )->assertForbidden();

    expect(Assignment::count())->toBe(0);
})->with(['completed', 'cancelled']);

it('prevents deleting a section while it contains an assignment', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    Assignment::create([
        ...assignmentTestPayload($section),
        'allow_late_submission' => true,
        'status' => 'draft',
        'created_by' => $lecturer->id,
    ]);

    asAcademic($lecturer)->deleteJson("/api/v1/course-offerings/{$offering->id}/sections/{$section->id}")
        ->assertUnprocessable()->assertJsonValidationErrors('section');

    expect(CourseSection::find($section->id))->not->toBeNull();
});

it('serves private assignment attachments only to enrolled students', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $pdf = UploadedFile::fake()->createWithContent(
        'petunjuk.pdf',
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
    );
    $response = asAcademic($lecturer)->postJson(
        "/api/v1/course-offerings/{$offering->id}/assignments",
        [...assignmentTestPayload($section), 'attachments' => [$pdf]],
    );
    $response->assertCreated()->assertJsonPath('data.attachments.0.original_name', 'petunjuk.pdf');
    asAcademic($lecturer)->postJson("/api/v1/assignments/{$response->json('data.id')}/publish")->assertOk();
    $mediaId = $response->json('data.attachments.0.id');
    $media = MediaFile::findOrFail($mediaId);

    expect($response->json('data.attachments.0'))->not->toHaveKey('path');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $student = makeStudentUser('231411109804');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);
    $otherStudent = makeStudentUser('231411109805');
    $otherStudent->assignRole('mahasiswa');

    $this->actingAs($student)->get(route('media.download', $media))
        ->assertRedirect('https://storage.example.test/signed');
    $this->actingAs($otherStudent)->get(route('media.download', $media))->assertForbidden();
});

it('locks grading fields after submissions and closes rather than deletes assignment history', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $assignment = Assignment::create([
        ...assignmentTestPayload($section),
        'allow_late_submission' => true,
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);
    $student = makeStudentUser('231411109801');
    $submission = AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
    ]);
    SubmissionAttempt::create([
        'assignment_submission_id' => $submission->id,
        'attempt_number' => 2,
        'submission_text' => 'Jawaban',
        'is_late' => false,
    ]);

    asAcademic($lecturer)->putJson("/api/v1/assignments/{$assignment->id}", [
        'max_score' => 90,
    ])->assertUnprocessable()->assertJsonValidationErrors('max_score');
    asAcademic($lecturer)->putJson("/api/v1/assignments/{$assignment->id}", [
        'max_attempts' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('max_attempts');

    asAcademic($lecturer)->deleteJson("/api/v1/assignments/{$assignment->id}")
        ->assertOk()->assertJsonPath('data.status', 'closed');
    expect(Assignment::find($assignment->id))->not->toBeNull()
        ->and(AssignmentSubmission::find($submission->id))->not->toBeNull();
});

it('shows only published tasks to active students and excludes inactive class enrollments', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $published = Assignment::create([
        ...assignmentTestPayload($section, ['title' => 'Tugas Terbit']),
        'allow_late_submission' => true,
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);
    Assignment::create([
        ...assignmentTestPayload($section, ['title' => 'Tugas Draf']),
        'allow_late_submission' => true,
        'status' => 'draft',
        'created_by' => $lecturer->id,
    ]);
    $student = makeStudentUser('231411109802');
    $student->assignRole('mahasiswa');
    DB::table('enrollments')->insert([
        'id' => (string) Str::uuid(),
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/assignments")
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $published->id)
        ->assertJsonPath('data.0.student_status.status', 'belum_dikumpulkan');

    DB::table('enrollments')->where('student_id', $student->student->id)->update(['status' => 'dropped']);
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/assignments")->assertForbidden();
});

it('keeps assignment listing queries bounded as the number of tasks grows', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $attributes = [
        ...assignmentTestPayload($section),
        'allow_late_submission' => true,
        'status' => 'published',
        'created_by' => $lecturer->id,
    ];
    Assignment::create($attributes);

    $connection = DB::connection();
    $connection->enableQueryLog();
    $connection->flushQueryLog();
    app(AssignmentService::class)->paginateForOffering($offering, [], $lecturer);
    $singleTaskQueries = count($connection->getQueryLog());

    foreach (range(1, 9) as $number) {
        Assignment::create(array_replace($attributes, ['title' => "Tugas {$number}"]));
    }

    $connection->flushQueryLog();
    app(AssignmentService::class)->paginateForOffering($offering, [], $lecturer);
    $multipleTaskQueries = count($connection->getQueryLog());
    $connection->disableQueryLog();

    expect($multipleTaskQueries)->toBeLessThanOrEqual($singleTaskQueries + 1);
});

it('creates tasks on the class page and displays student and lecturer task dashboards', function () {
    $offering = assignmentTestOffering();
    $lecturer = assignmentTestLecturer($offering);
    $section = assignmentTestSection($offering);
    $classUrl = "/kelas-saya/{$offering->id}";

    $this->actingAs($lecturer)->withHeader('Referer', $classUrl)
        ->post("{$classUrl}/tugas", assignmentTestPayload($section))
        ->assertRedirect();
    $assignment = Assignment::query()->firstOrFail();

    $this->actingAs($lecturer)->post("{$classUrl}/tugas/{$assignment->id}/terbitkan")
        ->assertRedirect();
    $student = makeStudentUser('231411109803');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);
    $submission = AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
        'submitted_at' => now(),
    ]);

    $this->actingAs($student)->get('/tugas')
        ->assertOk()->assertSee('Tugas Pemrograman')->assertSee('Dikumpulkan');
    $this->actingAs($lecturer)->get('/tugas')
        ->assertOk()->assertSee('Tugas Pemrograman')->assertSee('1 belum dinilai');
    expect(AssignmentSubmission::find($submission->id))->not->toBeNull();
});
