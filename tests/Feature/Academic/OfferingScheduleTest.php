<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\OfferingSchedule;
use App\Models\Semester;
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

function scheduleOfferingFixture(string $mode = 'offline', ?Semester $semester = null, ?StudyProgram $program = null): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $program ??= studyProgram();
    $semester ??= semesterFixture(academicYearFixture(['name' => '2025/2026 Schedule '.$sequence]));
    $course = Course::create([
        'study_program_id' => $program->id,
        'code' => 'SC'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Mata Kuliah Jadwal '.$sequence,
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => $mode,
        'status' => 'active',
    ]);
}

function schedulePayload(array $override = []): array
{
    return $override + [
        'day_of_week' => 1,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'room' => 'Ruang 101',
        'meeting_link' => null,
    ];
}

it('mengelola jadwal kelas melalui API dan mencatat audit log', function () {
    $admin = makeSuperAdmin();
    $offering = scheduleOfferingFixture();

    $created = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/schedules", schedulePayload())
        ->assertCreated()
        ->assertJsonPath('data.day_label', 'Senin')
        ->assertJsonPath('data.start_time', '08:00');
    $scheduleId = $created->json('data.id');
    $this->assertDatabaseHas('offering_schedules', ['id' => $scheduleId, 'room' => 'Ruang 101']);
    expect(DB::table('audit_logs')->where('action', 'offering_schedule.created')->exists())->toBeTrue();

    asAcademic($admin)->getJson("/api/v1/course-offerings/{$offering->id}/schedules")
        ->assertOk()
        ->assertJsonPath('data.0.id', $scheduleId);
    asAcademic($admin)->putJson("/api/v1/course-offerings/{$offering->id}/schedules/{$scheduleId}", [
        'end_time' => '10:30',
    ])->assertOk()->assertJsonPath('data.end_time', '10:30');
    $this->assertDatabaseHas('offering_schedules', ['id' => $scheduleId, 'end_time' => '10:30']);

    asAcademic($admin)->deleteJson("/api/v1/course-offerings/{$offering->id}/schedules/{$scheduleId}")->assertNoContent();
    $this->assertDatabaseMissing('offering_schedules', ['id' => $scheduleId]);
    expect(DB::table('audit_logs')->where('action', 'offering_schedule.deleted')->exists())->toBeTrue();
});

it('mengelola jadwal mingguan melalui halaman admin', function () {
    $admin = makeSuperAdmin();
    $offering = scheduleOfferingFixture();

    $this->actingAs($admin)->post("/admin/kelas/{$offering->id}/jadwal", schedulePayload())
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    $schedule = OfferingSchedule::where('course_offering_id', $offering->id)->firstOrFail();

    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}")->assertOk()->assertSee('Jadwal Mingguan');
    $this->actingAs($admin)->put("/admin/kelas/{$offering->id}/jadwal/{$schedule->id}", [
        'day_of_week' => 2,
        'start_time' => '09:00',
        'end_time' => '10:00',
        'room' => 'Ruang 202',
    ])->assertRedirect(route('admin.course-offerings.show', $offering));
    expect($schedule->fresh()->dayLabel())->toBe('Selasa');

    $this->actingAs($admin)->delete("/admin/kelas/{$offering->id}/jadwal/{$schedule->id}")
        ->assertRedirect(route('admin.course-offerings.show', $offering));
    expect(OfferingSchedule::find($schedule->id))->toBeNull();
});

it('menolak jadwal yang jamnya terbalik atau lokasi tidak sesuai mode kelas', function () {
    $admin = makeSuperAdmin();
    $offline = scheduleOfferingFixture('offline');
    $online = scheduleOfferingFixture('online');
    $hybrid = scheduleOfferingFixture('hybrid');

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offline->id}/schedules", schedulePayload(['room' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors('room');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$online->id}/schedules", schedulePayload(['room' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors('meeting_link');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$hybrid->id}/schedules", schedulePayload(['room' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors('room');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offline->id}/schedules", schedulePayload(['end_time' => '08:00']))
        ->assertUnprocessable()->assertJsonValidationErrors('end_time');
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offline->id}/schedules", schedulePayload(['day_of_week' => 8]))
        ->assertUnprocessable()->assertJsonValidationErrors('day_of_week');
});

it('mencegah jadwal bertumpang tindih tetapi mengizinkan jadwal berurutan dan hari berbeda', function () {
    $admin = makeSuperAdmin();
    $offering = scheduleOfferingFixture();
    $path = "/api/v1/course-offerings/{$offering->id}/schedules";

    asAcademic($admin)->postJson($path, schedulePayload())->assertCreated();
    asAcademic($admin)->postJson($path, schedulePayload(['start_time' => '09:30', 'end_time' => '11:00']))
        ->assertUnprocessable()->assertJsonValidationErrors('start_time');
    asAcademic($admin)->postJson($path, schedulePayload(['start_time' => '10:00', 'end_time' => '11:00']))
        ->assertCreated();
    asAcademic($admin)->postJson($path, schedulePayload(['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '10:00']))
        ->assertCreated();

    expect(OfferingSchedule::where('course_offering_id', $offering->id)->count())->toBe(3);
});

it('membatasi pengelolaan jadwal admin prodi ke prodi miliknya', function () {
    $semester = semesterFixture(academicYearFixture());
    $owned = scheduleOfferingFixture('offline', $semester, studyProgram());
    $outside = scheduleOfferingFixture('offline', $semester, otherProgram());
    $admin = makeAdminProdi(studyProgram());

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$owned->id}/schedules", schedulePayload())->assertCreated();
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$outside->id}/schedules", schedulePayload())->assertForbidden();

    expect(OfferingSchedule::where('course_offering_id', $outside->id)->exists())->toBeFalse();
});
