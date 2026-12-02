<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Academic\EnrollmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function enrollmentOfferingFixture(int $capacity = 10, string $status = 'active', ?Semester $semester = null, ?StudyProgram $program = null): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $program ??= studyProgram();
    $semester ??= semesterFixture(academicYearFixture(['name' => '2025/2026 Enrollment '.$sequence]));
    $course = Course::create([
        'study_program_id' => $program->id,
        'code' => 'EN'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Mata Kuliah Enrollment '.$sequence,
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => $capacity,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
}

function siblingEnrollmentOffering(CourseOffering $offering, string $classCode, array $overrides = []): CourseOffering
{
    return CourseOffering::create(array_replace([
        'course_id' => $offering->course_id,
        'semester_id' => $offering->semester_id,
        'class_code' => $classCode,
        'capacity' => 10,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ], $overrides));
}

function enrollmentPayload(string ...$studentIds): array
{
    return ['student_ids' => $studentIds];
}

function addActivityForEnrollment(CourseOffering $offering, string $activity, string $studentId, User $actor): void
{
    $id = (string) Str::uuid();
    $now = now();

    if ($activity === 'attendance') {
        $sessionId = (string) Str::uuid();
        DB::table('class_sessions')->insert([
            'id' => $sessionId,
            'course_offering_id' => $offering->id,
            'meeting_number' => 1,
            'start_at' => $now->copy()->addHour(),
            'end_at' => $now->copy()->addHours(2),
            'created_by' => $actor->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('attendances')->insert([
            'id' => $id,
            'class_session_id' => $sessionId,
            'student_id' => $studentId,
            'status' => 'present',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return;
    }

    $sectionId = (string) Str::uuid();
    DB::table('course_sections')->insert([
        'id' => $sectionId,
        'course_offering_id' => $offering->id,
        'title' => 'Bab 1',
        'position' => 1,
        'is_published' => true,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    if ($activity === 'assignment_submission') {
        $assignmentId = (string) Str::uuid();
        DB::table('assignments')->insert([
            'id' => $assignmentId,
            'course_section_id' => $sectionId,
            'title' => 'Tugas 1',
            'created_by' => $actor->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('assignment_submissions')->insert([
            'id' => $id,
            'assignment_id' => $assignmentId,
            'student_id' => $studentId,
            'status' => 'submitted',
            'submitted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return;
    }

    if ($activity === 'quiz_attempt') {
        $quizId = (string) Str::uuid();
        DB::table('quizzes')->insert([
            'id' => $quizId,
            'course_section_id' => $sectionId,
            'title' => 'Kuis 1',
            'duration_minutes' => 30,
            'created_by' => $actor->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('quiz_attempts')->insert([
            'id' => $id,
            'quiz_id' => $quizId,
            'student_id' => $studentId,
            'attempt_number' => 1,
            'started_at' => $now,
            'status' => 'in_progress',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return;
    }

    if ($activity === 'assessment_score') {
        $assessmentId = (string) Str::uuid();
        DB::table('assessment_items')->insert([
            'id' => $assessmentId,
            'course_offering_id' => $offering->id,
            'name' => 'UTS',
            'category' => 'midterm',
            'weight' => 30,
            'max_score' => 100,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('assessment_scores')->insert([
            'id' => $id,
            'assessment_item_id' => $assessmentId,
            'student_id' => $studentId,
            'score' => 80,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return;
    }

    DB::table('final_grades')->insert([
        'id' => $id,
        'course_offering_id' => $offering->id,
        'student_id' => $studentId,
        'final_score' => 85,
        'status' => 'draft',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
}

it('mendaftarkan mahasiswa tunggal dan batch serta mencegah duplikasi dan kapasitas berlebih', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture(capacity: 2);
    $first = makeStudentUser('221411100201')->student;
    $second = makeStudentUser('221411100202')->student;
    $third = makeStudentUser('221411100203')->student;
    $path = "/api/v1/course-offerings/{$offering->id}/enrollments";

    asAcademic($admin)->postJson($path, enrollmentPayload($first->id))
        ->assertCreated()->assertJsonPath('data.0.student.nim', '221411100201');
    asAcademic($admin)->postJson($path, enrollmentPayload($second->id))->assertCreated();
    asAcademic($admin)->postJson($path, enrollmentPayload($first->id))
        ->assertUnprocessable()->assertJsonValidationErrors('student_ids');
    asAcademic($admin)->postJson($path, enrollmentPayload($third->id))
        ->assertUnprocessable()->assertJsonValidationErrors('student_ids');

    $this->assertDatabaseHas('enrollments', ['course_offering_id' => $offering->id, 'student_id' => $first->id, 'status' => 'active']);
    expect(Enrollment::where('course_offering_id', $offering->id)->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'enrollment.created')->count())->toBe(2);
});

it('menolak enrollment mahasiswa nonaktif dan kelas yang dibatalkan atau telah selesai', function () {
    $admin = makeSuperAdmin();
    $inactive = makeStudentUser('221411100211')->student;
    $inactive->update(['status' => 'inactive']);
    $activeStudent = makeStudentUser('221411100212')->student;
    $activeOffering = enrollmentOfferingFixture();
    $cancelled = enrollmentOfferingFixture(status: 'cancelled');
    $completed = enrollmentOfferingFixture(status: 'completed');

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$activeOffering->id}/enrollments", enrollmentPayload($inactive->id))
        ->assertUnprocessable()->assertJsonValidationErrors('student_ids');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$cancelled->id}/enrollments", enrollmentPayload($activeStudent->id))
        ->assertUnprocessable()->assertJsonValidationErrors('course_offering');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$completed->id}/enrollments", enrollmentPayload($activeStudent->id))
        ->assertUnprocessable()->assertJsonValidationErrors('course_offering');

    expect(Enrollment::count())->toBe(0);
});

it('memeriksa kapasitas saat enrollment dropped diaktifkan kembali', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture(capacity: 1);
    $first = makeStudentUser('221411100221')->student;
    $second = makeStudentUser('221411100222')->student;
    $path = "/api/v1/course-offerings/{$offering->id}/enrollments";

    asAcademic($admin)->postJson($path, enrollmentPayload($first->id))->assertCreated();
    $enrollment = Enrollment::where('student_id', $first->id)->firstOrFail();
    asAcademic($admin)->putJson("{$path}/{$enrollment->id}", ['status' => 'dropped'])->assertOk();
    asAcademic($admin)->postJson($path, enrollmentPayload($second->id))->assertCreated();
    asAcademic($admin)->putJson("{$path}/{$enrollment->id}", ['status' => 'active'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($enrollment->fresh()->status)->toBe('dropped')
        ->and(Enrollment::where('course_offering_id', $offering->id)->where('status', 'active')->count())->toBe(1);
});

it('menampilkan dan mengelola enrollment melalui halaman admin', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $student = makeStudentUser('221411100231')->student;

    $this->actingAs($admin)->post("/admin/kelas/{$offering->id}/peserta", enrollmentPayload($student->id))
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    $enrollment = Enrollment::where('student_id', $student->id)->firstOrFail();
    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}")->assertOk()->assertSee('Peserta Kelas')->assertSee($student->nim);
    $this->actingAs($admin)->put("/admin/kelas/{$offering->id}/peserta/{$enrollment->id}", ['status' => 'completed'])
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    expect($enrollment->fresh()->status)->toBe('completed');
    $this->actingAs($admin)->delete("/admin/kelas/{$offering->id}/peserta/{$enrollment->id}")
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    expect(Enrollment::find($enrollment->id))->toBeNull();
});

it('menolak penghapusan enrollment setelah aktivitas attendance, tugas, kuis, nilai, atau nilai akhir', function (string $activity) {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $student = makeStudentUser('221411100241')->student;
    $enrollment = Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);
    addActivityForEnrollment($offering, $activity, $student->id, $admin);

    asAcademic($admin)->deleteJson("/api/v1/course-offerings/{$offering->id}/enrollments/{$enrollment->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enrollment');

    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id, 'status' => 'active']);
})->with([
    'attendance' => 'attendance',
    'assignment submission' => 'assignment_submission',
    'quiz attempt' => 'quiz_attempt',
    'assessment score' => 'assessment_score',
    'final grade' => 'final_grade',
]);

it('membatasi pengelolaan enrollment admin prodi ke prodi kelasnya', function () {
    $student = makeStudentUser('221411100251')->student;
    $outside = enrollmentOfferingFixture(program: otherProgram());
    $admin = makeAdminProdi(studyProgram());

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$outside->id}/enrollments", enrollmentPayload($student->id))
        ->assertForbidden();

    expect(Enrollment::count())->toBe(0);
});

it('menolak enrollment aktif pada kelas lain untuk mata kuliah dan semester yang sama', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $sibling = siblingEnrollmentOffering($offering, 'B');
    $student = makeStudentUser('221411100261')->student;
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    $response = asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($student->id),
    );

    $response->assertUnprocessable()->assertJsonValidationErrors('student_ids');
    $message = $response->json('errors.student_ids.0');
    $this->assertStringContainsString($student->full_name, $message);
    $this->assertStringContainsString($student->nim, $message);
    $this->assertStringContainsString($sibling->class_code, $message);
    $this->assertDatabaseMissing('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
    ]);
});

it('mengizinkan enrollment jika enrollment aktif pada kelas lain sudah dropped', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $sibling = siblingEnrollmentOffering($offering, 'B');
    $student = makeStudentUser('221411100262')->student;
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $student->id,
        'status' => 'dropped',
    ]);

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($student->id),
    )->assertCreated();

    $this->assertDatabaseHas('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);
});

it('mengizinkan enrollment aktif pada mata kuliah yang sama di semester lain', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $otherSemester = semesterFixture(academicYearFixture(['name' => '2026/2027 Enrollment Different Semester']));
    $sibling = siblingEnrollmentOffering($offering, 'B', ['semester_id' => $otherSemester->id]);
    $student = makeStudentUser('221411100263')->student;
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($student->id),
    )->assertCreated();

    $this->assertDatabaseHas('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);
});

it('mengabaikan enrollment aktif pada kelas yang dibatalkan', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $cancelledSibling = siblingEnrollmentOffering($offering, 'B', ['status' => 'cancelled']);
    $student = makeStudentUser('221411100264')->student;
    Enrollment::create([
        'course_offering_id' => $cancelledSibling->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($student->id),
    )->assertCreated();

    $this->assertDatabaseHas('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);
});

it('mengizinkan enrollment aktif pada mata kuliah berbeda di semester yang sama', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $otherCourseOffering = enrollmentOfferingFixture(semester: $offering->semester);
    $student = makeStudentUser('221411100265')->student;
    Enrollment::create([
        'course_offering_id' => $otherCourseOffering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($student->id),
    )->assertCreated();

    $this->assertDatabaseHas('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);
});

it('menolak seluruh batch jika satu mahasiswa memiliki enrollment aktif yang bentrok', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $sibling = siblingEnrollmentOffering($offering, 'B');
    $conflictingStudent = makeStudentUser('221411100266')->student;
    $otherStudent = makeStudentUser('221411100267')->student;
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $conflictingStudent->id,
        'status' => 'active',
    ]);

    asAcademic($admin)->postJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments",
        enrollmentPayload($conflictingStudent->id, $otherStudent->id),
    )->assertUnprocessable()->assertJsonValidationErrors('student_ids');

    $this->assertDatabaseMissing('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $conflictingStudent->id,
    ]);
    $this->assertDatabaseMissing('enrollments', [
        'course_offering_id' => $offering->id,
        'student_id' => $otherStudent->id,
    ]);
});

it('menolak reaktivasi jika mahasiswa memiliki enrollment aktif pada kelas lain yang bentrok', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $sibling = siblingEnrollmentOffering($offering, 'B');
    $student = makeStudentUser('221411100268')->student;
    $enrollment = Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => 'dropped',
    ]);
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    $response = asAcademic($admin)->putJson(
        "/api/v1/course-offerings/{$offering->id}/enrollments/{$enrollment->id}",
        ['status' => 'active'],
    );

    $response->assertUnprocessable()->assertJsonValidationErrors('status');
    $message = $response->json('errors.status.0');
    $this->assertStringContainsString($student->full_name, $message);
    $this->assertStringContainsString($student->nim, $message);
    $this->assertStringContainsString($sibling->class_code, $message);
    expect($enrollment->fresh()->status)->toBe('dropped');
});

it('menyembunyikan mahasiswa yang memiliki enrollment aktif pada kelas paralel dari daftar tersedia', function () {
    $admin = makeSuperAdmin();
    $offering = enrollmentOfferingFixture();
    $sibling = siblingEnrollmentOffering($offering, 'B');
    $student = makeStudentUser('221411100269')->student;
    Enrollment::create([
        'course_offering_id' => $sibling->id,
        'student_id' => $student->id,
        'status' => 'active',
    ]);

    $availableStudents = app(EnrollmentService::class)->availableStudents($offering, $admin);

    expect($availableStudents->contains('id', $student->id))->toBeFalse();
});
