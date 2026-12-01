<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\StudyProgram;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function courseFixtureForPhase3b(StudyProgram $program, array $override = []): Course
{
    return Course::create($override + [
        'study_program_id' => $program->id,
        'code' => 'SI201',
        'name' => 'Analisis Sistem Informasi',
        'credits' => 3,
        'is_active' => true,
    ]);
}

function coursePayloadForPhase3b(StudyProgram $program, array $override = []): array
{
    return $override + [
        'study_program_id' => $program->id,
        'code' => 'SI201',
        'name' => 'Analisis Sistem Informasi',
        'credits' => 3,
        'description' => 'Materi dasar analisis sistem.',
        'is_active' => true,
    ];
}

it('mengelola mata kuliah melalui API dan mencatat audit log', function () {
    $program = studyProgram();
    $admin = makeSuperAdmin();

    $created = asAcademic($admin)->postJson('/api/v1/courses', coursePayloadForPhase3b($program))
        ->assertCreated()
        ->assertJsonPath('data.code', 'SI201')
        ->assertJsonPath('data.study_program.code', 'SI');
    $courseId = $created->json('data.id');

    $this->assertDatabaseHas('courses', ['id' => $courseId, 'study_program_id' => $program->id]);
    expect(DB::table('audit_logs')->where('action', 'course.created')->exists())->toBeTrue();

    asAcademic($admin)->getJson("/api/v1/courses/{$courseId}")->assertOk()->assertJsonPath('data.name', 'Analisis Sistem Informasi');
    asAcademic($admin)->putJson("/api/v1/courses/{$courseId}", ['name' => 'Analisis dan Perancangan Sistem'])
        ->assertOk()->assertJsonPath('data.name', 'Analisis dan Perancangan Sistem');
    $this->assertDatabaseHas('courses', ['id' => $courseId, 'name' => 'Analisis dan Perancangan Sistem']);

    asAcademic($admin)->deleteJson("/api/v1/courses/{$courseId}")->assertNoContent();
    $this->assertDatabaseMissing('courses', ['id' => $courseId]);
    expect(DB::table('audit_logs')->where('action', 'course.deleted')->exists())->toBeTrue();
});

it('mengelola mata kuliah melalui halaman web', function () {
    $admin = makeSuperAdmin();
    $program = studyProgram();
    $payload = coursePayloadForPhase3b($program, ['code' => 'SI202', 'name' => 'Basis Data']);

    $this->actingAs($admin)->get('/admin/mata-kuliah')->assertOk()->assertSee('Mata Kuliah');
    $this->actingAs($admin)->get('/admin/mata-kuliah/tambah')->assertOk()->assertSee('Buat mata kuliah');
    $this->actingAs($admin)->post('/admin/mata-kuliah', $payload)->assertRedirect(route('admin.courses.index'));

    $course = Course::where('code', 'SI202')->firstOrFail();
    $this->actingAs($admin)->get("/admin/mata-kuliah/{$course->id}/ubah")->assertOk()->assertSee('Basis Data');
    $this->actingAs($admin)->put("/admin/mata-kuliah/{$course->id}", ['name' => 'Basis Data Lanjut'])
        ->assertRedirect(route('admin.courses.index'));
    expect($course->fresh()->name)->toBe('Basis Data Lanjut');

    $this->actingAs($admin)->delete("/admin/mata-kuliah/{$course->id}")->assertRedirect(route('admin.courses.index'));
    expect(Course::find($course->id))->toBeNull();
});

it('membatasi mata kuliah admin prodi dan mengizinkan super admin melihat semua prodi', function () {
    $program = studyProgram();
    $otherProgram = otherProgram();
    $owned = courseFixtureForPhase3b($program);
    $outside = courseFixtureForPhase3b($otherProgram, ['code' => 'TI201']);
    $admin = makeAdminProdi($program);

    asAcademic($admin)->getJson('/api/v1/courses')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $owned->id);
    asAcademic($admin)->getJson("/api/v1/courses/{$outside->id}")->assertForbidden();
    asAcademic($admin)->postJson('/api/v1/courses', coursePayloadForPhase3b($otherProgram, ['code' => 'TI202']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('study_program_id');

});

it('mengizinkan super admin melihat mata kuliah semua prodi', function () {
    courseFixtureForPhase3b(studyProgram());
    courseFixtureForPhase3b(otherProgram(), ['code' => 'TI201']);

    asAcademic(makeSuperAdmin())->getJson('/api/v1/courses')->assertOk()->assertJsonCount(2, 'data');
});

it('menolak pengubahan identitas dan penghapusan mata kuliah yang sudah memiliki kelas', function () {
    $program = studyProgram();
    $course = courseFixtureForPhase3b($program);
    $semester = semesterFixture(academicYearFixture());
    CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
    ]);
    $admin = makeSuperAdmin();

    asAcademic($admin)->putJson("/api/v1/courses/{$course->id}", ['code' => 'SI202'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    asAcademic($admin)->putJson("/api/v1/courses/{$course->id}", ['study_program_id' => otherProgram()->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    asAcademic($admin)->putJson("/api/v1/courses/{$course->id}", ['name' => 'Nama baru'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Nama baru');
    asAcademic($admin)->deleteJson("/api/v1/courses/{$course->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('course');

    $this->assertDatabaseHas('courses', ['id' => $course->id, 'code' => 'SI201']);
});

it('menolak akses halaman mata kuliah kepada pengguna tanpa permission akademik', function () {
    $student = makeStudentUser('220411100099');
    $student->assignRole('mahasiswa');

    $this->actingAs($student)->get('/admin/mata-kuliah')->assertForbidden();
});
