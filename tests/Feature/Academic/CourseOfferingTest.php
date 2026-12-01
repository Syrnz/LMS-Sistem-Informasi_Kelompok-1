<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\OfferingLecturer;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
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

function courseForOfferingTest(StudyProgram $program, array $override = []): Course
{
    return Course::create($override + [
        'study_program_id' => $program->id,
        'code' => 'SI301',
        'name' => 'Manajemen Proyek Sistem Informasi',
        'credits' => 3,
        'is_active' => true,
    ]);
}

function offeringForTest(Course $course, Semester $semester, array $override = []): CourseOffering
{
    return CourseOffering::create($override + [
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 35,
        'delivery_mode' => 'offline',
        'status' => 'draft',
    ]);
}

function offeringPayloadForTest(Course $course, Semester $semester, array $override = []): array
{
    return $override + [
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'B',
        'capacity' => 35,
        'delivery_mode' => 'hybrid',
        'status' => 'active',
    ];
}

function insertOfferingChildForTest(string $table, CourseOffering $offering, User $actor): void
{
    $values = match ($table) {
        'enrollments' => [
            'student_id' => makeStudentUser('221411100111')->student->id,
            'enrolled_at' => now(),
            'status' => 'active',
        ],
        'course_sections' => [
            'title' => 'Materi pengantar',
            'position' => 1,
            'is_published' => false,
        ],
        'class_sessions' => [
            'meeting_number' => 1,
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHour(),
            'status' => 'scheduled',
            'attendance_mode' => 'manual',
            'created_by' => $actor->id,
        ],
        'assessment_items' => [
            'name' => 'Ujian Tengah Semester',
            'category' => 'midterm',
            'weight' => 30,
            'max_score' => 100,
        ],
        'discussion_threads' => [
            'user_id' => $actor->id,
            'title' => 'Diskusi kelas',
            'content' => 'Pertanyaan diskusi.',
            'status' => 'open',
        ],
    };

    DB::table($table)->insert($values + [
        'id' => (string) Str::uuid(),
        'course_offering_id' => $offering->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('mengelola kelas penawaran melalui API dan mencatat audit log', function () {
    $semester = semesterFixture(academicYearFixture());
    $course = courseForOfferingTest(studyProgram());
    $admin = makeSuperAdmin();
    $payload = offeringPayloadForTest($course, $semester);

    $created = asAcademic($admin)->postJson('/api/v1/course-offerings', $payload)
        ->assertCreated()
        ->assertJsonPath('data.class_code', 'B')
        ->assertJsonPath('data.course.code', 'SI301');
    $offeringId = $created->json('data.id');
    $this->assertDatabaseHas('course_offerings', ['id' => $offeringId, 'status' => 'active']);
    expect(DB::table('audit_logs')->where('action', 'course_offering.created')->exists())->toBeTrue();

    asAcademic($admin)->getJson("/api/v1/course-offerings/{$offeringId}")->assertOk()->assertJsonPath('data.semester.name', 'Ganjil 2025/2026');
    asAcademic($admin)->putJson("/api/v1/course-offerings/{$offeringId}", ['capacity' => 40])
        ->assertOk()->assertJsonPath('data.capacity', 40);
    $this->assertDatabaseHas('course_offerings', ['id' => $offeringId, 'capacity' => 40]);

    asAcademic($admin)->deleteJson("/api/v1/course-offerings/{$offeringId}")->assertNoContent();
    $this->assertDatabaseMissing('course_offerings', ['id' => $offeringId]);
    expect(DB::table('audit_logs')->where('action', 'course_offering.deleted')->exists())->toBeTrue();
});

it('mengelola kelas penawaran melalui halaman web', function () {
    $admin = makeSuperAdmin();
    $semester = semesterFixture(academicYearFixture());
    $course = courseForOfferingTest(studyProgram());
    $payload = offeringPayloadForTest($course, $semester);

    $this->actingAs($admin)->get('/admin/kelas')->assertOk()->assertSee('Kelas Perkuliahan');
    $this->actingAs($admin)->get('/admin/kelas/tambah')->assertOk()->assertSee('Buat kelas');
    $this->actingAs($admin)->post('/admin/kelas', $payload)->assertRedirect();

    $offering = CourseOffering::where('class_code', 'B')->firstOrFail();
    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}")->assertOk()->assertSee('Tim dosen pengampu');
    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}/ubah")->assertOk()->assertSee('Simpan perubahan');
    $this->actingAs($admin)->put("/admin/kelas/{$offering->id}", ['capacity' => 50])->assertRedirect();
    expect($offering->fresh()->capacity)->toBe(50);
    $this->actingAs($admin)->delete("/admin/kelas/{$offering->id}")->assertRedirect(route('admin.course-offerings.index'));
    expect(CourseOffering::find($offering->id))->toBeNull();
});

it('mengelola dosen pengampu melalui halaman detail kelas', function () {
    $admin = makeSuperAdmin();
    $offering = offeringForTest(
        courseForOfferingTest(studyProgram()),
        semesterFixture(academicYearFixture()),
    );
    $lecturer = makeLecturerUser('0712345631')->lecturer;

    $this->actingAs($admin)->post("/admin/kelas/{$offering->id}/dosen", [
        'lecturer_id' => $lecturer->id,
        'teaching_role' => 'coordinator',
    ])->assertRedirect(route('admin.course-offerings.show', $offering));

    $assignment = OfferingLecturer::where('course_offering_id', $offering->id)->firstOrFail();
    $this->actingAs($admin)->put("/admin/kelas/{$offering->id}/dosen/{$assignment->id}", [
        'teaching_role' => 'assistant',
    ])->assertRedirect(route('admin.course-offerings.show', $offering));
    expect($assignment->fresh()->teaching_role)->toBe('assistant');

    $this->actingAs($admin)->delete("/admin/kelas/{$offering->id}/dosen/{$assignment->id}")
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    expect(OfferingLecturer::find($assignment->id))->toBeNull();
});

it('membatasi kelas berdasarkan scope prodi admin dan memberi akses penuh kepada super admin', function () {
    $semester = semesterFixture(academicYearFixture());
    $program = studyProgram();
    $otherProgram = otherProgram();
    $owned = offeringForTest(courseForOfferingTest($program), $semester);
    $outside = offeringForTest(courseForOfferingTest($otherProgram, ['code' => 'TI301']), $semester, ['class_code' => 'C']);
    $admin = makeAdminProdi($program);

    asAcademic($admin)->getJson('/api/v1/course-offerings')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $owned->id);
    asAcademic($admin)->getJson("/api/v1/course-offerings/{$outside->id}")->assertForbidden();
    asAcademic($admin)->postJson('/api/v1/course-offerings', offeringPayloadForTest($outside->course, $semester, ['class_code' => 'D']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('course_id');

});

it('mengizinkan super admin melihat kelas dari semua prodi', function () {
    $semester = semesterFixture(academicYearFixture());
    offeringForTest(courseForOfferingTest(studyProgram()), $semester);
    offeringForTest(courseForOfferingTest(otherProgram(), ['code' => 'TI301']), $semester, ['class_code' => 'C']);

    asAcademic(makeSuperAdmin())->getJson('/api/v1/course-offerings')->assertOk()->assertJsonCount(2, 'data');
});

it('menugaskan dosen aktif, mencegah duplikasi, dan menjaga satu koordinator per kelas', function () {
    $offering = offeringForTest(courseForOfferingTest(studyProgram()), semesterFixture(academicYearFixture()));
    $firstLecturer = makeLecturerUser('0712345611')->lecturer;
    $secondLecturer = makeLecturerUser('0712345612')->lecturer;
    $admin = makeSuperAdmin();

    $first = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/lecturers", [
        'lecturer_id' => $firstLecturer->id,
        'teaching_role' => 'coordinator',
    ])->assertCreated()->assertJsonPath('data.teaching_role', 'coordinator');
    $assignmentId = $first->json('data.id');
    $this->assertDatabaseHas('offering_lecturers', ['id' => $assignmentId, 'teaching_role' => 'coordinator']);

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/lecturers", [
        'lecturer_id' => $firstLecturer->id,
        'teaching_role' => 'lecturer',
    ])->assertUnprocessable()->assertJsonValidationErrors('lecturer_id');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/lecturers", [
        'lecturer_id' => $secondLecturer->id,
        'teaching_role' => 'coordinator',
    ])->assertUnprocessable()->assertJsonValidationErrors('teaching_role');

    $secondAssignment = OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $secondLecturer->id,
        'teaching_role' => 'assistant',
    ]);
    asAcademic($admin)->putJson("/api/v1/course-offerings/{$offering->id}/lecturers/{$secondAssignment->id}", ['teaching_role' => 'coordinator'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('teaching_role');
    asAcademic($admin)->putJson("/api/v1/course-offerings/{$offering->id}/lecturers/{$assignmentId}", ['teaching_role' => 'lecturer'])
        ->assertOk()
        ->assertJsonPath('data.teaching_role', 'lecturer');
    asAcademic($admin)->deleteJson("/api/v1/course-offerings/{$offering->id}/lecturers/{$assignmentId}")->assertNoContent();

    expect(DB::table('audit_logs')->whereIn('action', [
        'offering_lecturer.assigned',
        'offering_lecturer.updated',
        'offering_lecturer.removed',
    ])->distinct('action')->count('action'))->toBe(3);
});

it('menolak penugasan dosen tidak aktif dan dosen di luar scope admin prodi', function () {
    $program = studyProgram();
    $otherProgram = otherProgram();
    $offering = offeringForTest(courseForOfferingTest($program), semesterFixture(academicYearFixture()));
    $inactiveUser = makeLecturerUser('0712345621');
    $inactiveUser->lecturer->update(['status' => 'inactive']);
    $outsideLecturer = makeLecturerUser('0712345622');
    $outsideLecturer->lecturer->update(['study_program_id' => $otherProgram->id]);
    $admin = makeAdminProdi($program);

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/lecturers", [
        'lecturer_id' => $inactiveUser->lecturer->id,
        'teaching_role' => 'lecturer',
    ])->assertUnprocessable()->assertJsonValidationErrors('lecturer_id');

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/lecturers", [
        'lecturer_id' => $outsideLecturer->lecturer->id,
        'teaching_role' => 'lecturer',
    ])->assertUnprocessable()->assertJsonValidationErrors('lecturer_id');
});

it('menolak perubahan identitas kelas bila sudah ada enrollment, section, atau sesi', function () {
    $actor = makeSuperAdmin();
    $semester = semesterFixture(academicYearFixture());
    $tables = ['enrollments', 'course_sections', 'class_sessions'];

    foreach ($tables as $index => $table) {
        $course = courseForOfferingTest(studyProgram(), ['code' => 'SI30'.($index + 2)]);
        $offering = offeringForTest($course, $semester, ['class_code' => 'K'.$index]);
        insertOfferingChildForTest($table, $offering, $actor);

        asAcademic($actor)->putJson("/api/v1/course-offerings/{$offering->id}", ['class_code' => 'Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('class_code');
        $this->assertDatabaseHas('course_offerings', ['id' => $offering->id, 'class_code' => 'K'.$index]);
    }
});

it('menolak penghapusan kelas yang memiliki salah satu data anak', function () {
    $actor = makeSuperAdmin();
    $semester = semesterFixture(academicYearFixture());
    $tables = ['enrollments', 'course_sections', 'class_sessions', 'assessment_items', 'discussion_threads'];

    foreach ($tables as $index => $table) {
        $course = courseForOfferingTest(studyProgram(), ['code' => 'SI40'.($index + 1)]);
        $offering = offeringForTest($course, $semester, ['class_code' => 'D'.$index]);
        insertOfferingChildForTest($table, $offering, $actor);

        asAcademic($actor)->deleteJson("/api/v1/course-offerings/{$offering->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('course_offering');
        $this->assertDatabaseHas('course_offerings', ['id' => $offering->id]);
    }
});

it('menolak kelas pada halaman web untuk pengguna tanpa permission akademik', function () {
    $student = makeStudentUser('220411100098');
    $student->assignRole('mahasiswa');

    $this->actingAs($student)->get('/admin/kelas')->assertForbidden();
});
