<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Services\Learning\SubmissionGradingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

function gradingTestFixture(string $offeringStatus = 'active'): array
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Grading '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'GR'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Penilaian Uji '.$sequence,
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $offeringStatus,
    ]);
    $lecturer = makeLecturerUser('0766'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);
    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Penilaian',
        'position' => 1,
        'is_published' => true,
    ]);
    $assignment = Assignment::create([
        'course_section_id' => $section->id,
        'title' => 'Tugas Penilaian',
        'description' => 'Jawab pertanyaan.',
        'max_score' => 100,
        'open_at' => now()->subHour(),
        'due_at' => now()->addHour(),
        'close_at' => now()->addHours(2),
        'allow_late_submission' => true,
        'max_attempts' => 2,
        'submission_type' => 'text',
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);

    return compact('offering', 'lecturer', 'section', 'assignment');
}

function gradingTestStudent(CourseOffering $offering, string $nim, string $name = 'Mahasiswa Penilaian'): User
{
    $student = makeStudentUser($nim);
    $student->assignRole('mahasiswa');
    $student->student->update(['full_name' => $name]);
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    return $student;
}

function gradingTestSubmission(Assignment $assignment, User $student, array $overrides = []): AssignmentSubmission
{
    $submission = AssignmentSubmission::create(array_replace([
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
        'submitted_at' => now(),
    ], $overrides));

    SubmissionAttempt::create([
        'assignment_submission_id' => $submission->id,
        'attempt_number' => 1,
        'submission_text' => 'Jawaban yang dikumpulkan.',
        'submitted_at' => now(),
        'is_late' => false,
    ]);

    return $submission;
}

it('grades submissions atomically and audits each successful score', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture();
    $firstStudent = gradingTestStudent($offering, '251411120101');
    $secondStudent = gradingTestStudent($offering, '251411120102');
    $first = gradingTestSubmission($assignment, $firstStudent);
    $second = gradingTestSubmission($assignment, $secondStudent);
    $url = "/api/v1/assignments/{$assignment->id}/submissions/grades";

    asAcademic($lecturer)->putJson($url, ['entries' => [
        ['assignment_submission_id' => $first->id, 'score' => 85, 'feedback' => 'Baik.'],
        ['assignment_submission_id' => $second->id, 'score' => 101, 'feedback' => 'Nilai di luar batas.'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('entries.1.score');

    expect($first->fresh()->status)->toBe('submitted')
        ->and($second->fresh()->status)->toBe('submitted')
        ->and(DB::table('audit_logs')->where('action', 'submission.graded')->count())->toBe(0);

    asAcademic($lecturer)->putJson($url, ['entries' => [
        ['assignment_submission_id' => $first->id, 'score' => '85.50', 'feedback' => 'Baik.'],
        ['assignment_submission_id' => $second->id, 'score' => 72, 'feedback' => 'Perlu diperbaiki.'],
    ]])->assertOk()->assertJsonPath('meta.updated', 2);

    expect($first->fresh()->status)->toBe('graded')
        ->and((float) $first->fresh()->score)->toBe(85.5)
        ->and($first->fresh()->feedback)->toBe('Baik.')
        ->and(DB::table('audit_logs')->where('action', 'submission.graded')->count())->toBe(2);

    $audit = DB::table('audit_logs')->where('action', 'submission.graded')->where('entity_id', $first->id)->first();
    expect(json_decode($audit->old_values, true)['status'])->toBe('submitted')
        ->and((float) json_decode($audit->new_values, true)['score'])->toBe(85.5);
});

it('rejects negative, over-maximum, and over-precision scores', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120118');
    $submission = gradingTestSubmission($assignment, $student);
    $url = "/api/v1/assignment-submissions/{$submission->id}/grade";

    foreach ([-0.01, 100.01, 10.001] as $score) {
        asAcademic($lecturer)->putJson($url, ['score' => $score])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('score');
    }

    expect($submission->fresh()->status)->toBe('submitted')
        ->and(DB::table('audit_logs')->where('action', 'submission.graded')->count())->toBe(0);
});

it('keeps previous grading hidden from a student after a new attempt', function () {
    ['offering' => $offering, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120103');
    $submission = gradingTestSubmission($assignment, $student, [
        'status' => 'submitted',
        'score' => 93,
        'feedback' => 'Penilaian sebelumnya.',
        'graded_by' => makeLecturerUser('0766999999')->id,
        'graded_at' => now()->subMinute(),
    ]);

    asAcademic($student)->getJson("/api/v1/assignments/{$assignment->id}/my-submission")
        ->assertOk()
        ->assertJsonPath('data.submission.status', 'submitted')
        ->assertJsonMissingPath('data.submission.score')
        ->assertJsonMissingPath('data.submission.feedback');

    expect($submission->fresh()->score)->toBe('93.00');
});

it('allows assistants to view submissions but prevents them from grading', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture('completed');
    $student = gradingTestStudent($offering, '251411120104');
    $submission = gradingTestSubmission($assignment, $student);
    $assistant = makeLecturerUser('0766888801');
    $assistant->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $assistant->lecturer->id,
        'teaching_role' => 'assistant',
    ]);

    asAcademic($assistant)->getJson("/api/v1/assignments/{$assignment->id}/submissions")
        ->assertOk();
    asAcademic($assistant)->putJson("/api/v1/assignment-submissions/{$submission->id}/grade", ['score' => 70])
        ->assertForbidden();
});

it('denies grading by a lecturer assigned to another class', function () {
    ['offering' => $offering, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120107');
    $submission = gradingTestSubmission($assignment, $student);
    $otherLecturer = makeLecturerUser('0766888802');
    $otherLecturer->assignRole('dosen');

    asAcademic($otherLecturer)->putJson("/api/v1/assignment-submissions/{$submission->id}/grade", ['score' => 70])
        ->assertForbidden();
});

it('allows the assigned lecturer to grade after a class is completed', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture('completed');
    $student = gradingTestStudent($offering, '251411120108');
    $submission = gradingTestSubmission($assignment, $student);

    asAcademic($lecturer)->putJson("/api/v1/assignment-submissions/{$submission->id}/grade", ['score' => 70])
        ->assertOk()->assertJsonPath('data.status', 'graded');
});

it('allows an in-scope program administrator to grade and denies an administrator outside the program', function () {
    ['offering' => $offering, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120109');
    $submission = gradingTestSubmission($assignment, $student);
    $admin = makeAdminProdi(studyProgram(), 'grading-admin@trunojoyo.ac.id');

    asAcademic($admin)->putJson("/api/v1/assignment-submissions/{$submission->id}/grade", ['score' => 80])
        ->assertOk()->assertJsonPath('data.status', 'graded');
});

it('denies a program administrator from grading a class outside their scope', function () {
    ['offering' => $offering, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120110');
    $submission = gradingTestSubmission($assignment, $student);
    $admin = makeAdminProdi(otherProgram(), 'grading-admin-outside@trunojoyo.ac.id');

    asAcademic($admin)->putJson("/api/v1/assignment-submissions/{$submission->id}/grade", ['score' => 80])
        ->assertForbidden();
});

it('returns a paginated grading roster with bounded queries and exports a safe report', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture();
    $firstStudent = gradingTestStudent($offering, '251411120105', '=HYPERLINK("https://example.test","Nama")');
    $secondStudent = gradingTestStudent($offering, '251411120106');
    $firstSubmission = gradingTestSubmission($assignment, $firstStudent, [
        'status' => 'graded',
        'score' => 85.5,
        'graded_by' => $lecturer->id,
        'graded_at' => now(),
    ]);
    DB::table('submission_attempts')
        ->where('assignment_submission_id', $firstSubmission->id)
        ->update(['is_late' => true]);
    $connection = DB::connection();
    $connection->enableQueryLog();
    $connection->flushQueryLog();
    app(SubmissionGradingService::class)->listSubmissions($assignment, [], $lecturer);
    $queriesWithTwo = count($connection->getQueryLog());

    foreach (range(7, 16) as $number) {
        gradingTestStudent($offering, '2514111201'.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
    }

    $connection->flushQueryLog();
    app(SubmissionGradingService::class)->listSubmissions($assignment, [], $lecturer);
    $queriesWithMore = count($connection->getQueryLog());
    $connection->disableQueryLog();
    expect($queriesWithMore)->toBeLessThanOrEqual($queriesWithTwo + 1);

    asAcademic($lecturer)->getJson("/api/v1/course-offerings/{$offering->id}/assignment-report")
        ->assertOk()
        ->assertJsonPath('meta.summary.assignment_count', 1)
        ->assertJsonPath('meta.summary.missing_count', 11)
        ->assertJsonPath('meta.summary.late_count', 1)
        ->assertJsonPath('meta.summary.average_score', 85.5);

    $this->actingAs($lecturer)->get(route('my-classes.assignment-report.show', $offering))
        ->assertOk()
        ->assertSee('Matriks nilai tugas')
        ->assertSee('Rata-rata nilai');
    asAcademic($lecturer)->get("/api/v1/course-offerings/{$offering->id}/assignment-report.csv")
        ->assertOk();
    $response = asAcademic($lecturer)->get("/api/v1/course-offerings/{$offering->id}/assignment-report.csv");
    expect($response->streamedContent())->toContain("'=HYPERLINK");
});

it('renders web submission reviews and safely displays feedback after grading', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = gradingTestFixture();
    $student = gradingTestStudent($offering, '251411120117');
    $submission = gradingTestSubmission($assignment, $student);

    $this->actingAs($lecturer)->get(route('my-classes.submissions.index', [$offering, $assignment]))
        ->assertOk()
        ->assertSee('Penilaian Tugas')
        ->assertSee($student->student->full_name);
    $this->actingAs($lecturer)->get(route('my-classes.submissions.show', [$offering, $assignment, $submission]))
        ->assertOk()
        ->assertSee('Riwayat percobaan')
        ->assertSee('Beri penilaian');

    $feedback = '<script>alert(1)</script>';
    $this->actingAs($lecturer)->put(
        route('my-classes.submissions.grade', [$offering, $assignment, $submission]),
        ['score' => 90, 'feedback' => $feedback],
    )->assertRedirect();
    $this->actingAs($lecturer)->put(
        route('my-classes.submissions.grade', [$offering, $assignment, $submission]),
        ['score' => 91, 'feedback' => 'Nilai dikoreksi.'],
    )->assertRedirect();
    $this->actingAs($student)->get(route('my-classes.assignments.show', [$offering, $assignment]))
        ->assertOk()
        ->assertSee('91,00')
        ->assertSee('Nilai dikoreksi.')
        ->assertDontSee('<script>alert(1)</script>', false);

    $audits = DB::table('audit_logs')->where('action', 'submission.graded')->where('entity_id', $submission->id)->orderBy('created_at')->get();
    expect($audits)->toHaveCount(2)
        ->and((float) json_decode($audits[0]->new_values, true)['score'])->toBe(90.0)
        ->and((float) json_decode($audits[1]->old_values, true)['score'])->toBe(90.0)
        ->and((float) json_decode($audits[1]->new_values, true)['score'])->toBe(91.0);
});
