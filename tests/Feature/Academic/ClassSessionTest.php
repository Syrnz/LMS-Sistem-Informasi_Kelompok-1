<?php

use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\OfferingSchedule;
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

function classSessionLecturer5A(CourseOffering $offering, string $role = 'lecturer'): User
{
    static $sequence = 0;
    $sequence++;
    $user = makeLecturerUser('0855'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $user->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function classSessionPayload5A(array $overrides = []): array
{
    return array_replace([
        'meeting_number' => 1,
        'title' => 'Pengantar perkuliahan',
        'description' => 'Materi dan diskusi awal.',
        'start_at' => '2025-09-01 08:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_open_at' => null,
        'attendance_close_at' => null,
        'attendance_mode' => 'manual',
        'room' => 'Ruang 101',
        'meeting_link' => null,
    ], $overrides);
}

function classSessionSchedule5A(CourseOffering $offering, array $overrides = []): OfferingSchedule
{
    return OfferingSchedule::create(array_replace([
        'course_offering_id' => $offering->id,
        'day_of_week' => 1,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'room' => 'Ruang Jadwal',
        'meeting_link' => 'https://meeting.example.test/kelas',
    ], $overrides));
}

function insertAttendance5A(ClassSession $session, string $studentId, string $status, ?string $recordedBy): void
{
    DB::table('attendances')->insert([
        'id' => (string) Str::uuid(),
        'class_session_id' => $session->id,
        'student_id' => $studentId,
        'status' => $status,
        'check_in_at' => $status === 'present' || $status === 'late' ? now() : null,
        'recorded_by' => $recordedBy,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('mengelola pertemuan melalui API dan mencatat perubahan audit', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $path = "/api/v1/course-offerings/{$offering->id}/sessions";

    $created = asAcademic($admin)->postJson($path, classSessionPayload5A([
        'attendance_mode' => 'self_checkin',
        'attendance_open_at' => '2025-09-01 07:45:00',
        'attendance_close_at' => '2025-09-01 10:15:00',
    ]))->assertCreated()
        ->assertJsonPath('data.meeting_number', 1)
        ->assertJsonPath('data.status', 'scheduled')
        ->assertJsonPath('data.attendance_mode', 'self_checkin');
    $sessionId = $created->json('data.id');

    expect($created->json('data.attendance_code'))->toMatch('/^[A-Z0-9]{8}$/');
    $this->assertDatabaseHas('class_sessions', [
        'id' => $sessionId,
        'course_offering_id' => $offering->id,
        'status' => 'scheduled',
        'attendance_mode' => 'self_checkin',
    ]);

    asAcademic($admin)->getJson($path)->assertOk()->assertJsonPath('data.0.id', $sessionId);
    asAcademic($admin)->getJson("{$path}/{$sessionId}")->assertOk()->assertJsonPath('data.attendance_code', $created->json('data.attendance_code'));
    asAcademic($admin)->putJson("{$path}/{$sessionId}", ['title' => 'Judul diperbarui'])
        ->assertOk()->assertJsonPath('data.title', 'Judul diperbarui');
    asAcademic($admin)->deleteJson("{$path}/{$sessionId}")->assertNoContent();

    $this->assertDatabaseMissing('class_sessions', ['id' => $sessionId]);
    expect(DB::table('audit_logs')->whereIn('action', [
        'class_session.created',
        'class_session.updated',
        'class_session.deleted',
    ])->distinct('action')->count('action'))->toBe(3);
});

it('mengelola pertemuan lewat halaman dosen dan menampilkan sesi bagi pengelola admin', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = classSessionLecturer5A($offering, 'coordinator');
    $showPath = "/kelas-saya/{$offering->id}";

    $this->actingAs($lecturer)->get($showPath)->assertOk()->assertSee('Pertemuan Kelas')->assertSee('Tambah pertemuan');
    $this->actingAs($lecturer)->post("{$showPath}/pertemuan", classSessionPayload5A())
        ->assertRedirect($showPath);
    $session = ClassSession::where('course_offering_id', $offering->id)->firstOrFail();

    $this->actingAs($lecturer)->put("{$showPath}/pertemuan/{$session->id}", ['title' => 'Pertemuan diperbarui'])
        ->assertRedirect($showPath);
    $this->assertDatabaseHas('class_sessions', ['id' => $session->id, 'title' => 'Pertemuan diperbarui']);
    $this->actingAs($lecturer)->post("{$showPath}/pertemuan/{$session->id}/status", ['status' => 'open'])
        ->assertRedirect($showPath);
    $this->actingAs($lecturer)->delete("{$showPath}/pertemuan/{$session->id}")
        ->assertRedirect($showPath);
    $this->assertDatabaseMissing('class_sessions', ['id' => $session->id]);

    $admin = makeSuperAdmin();
    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}")
        ->assertOk()->assertSee('Pertemuan Kelas')->assertSee('Buat pertemuan dari jadwal');
    $this->actingAs($admin)->post("/admin/kelas/{$offering->id}/pertemuan", classSessionPayload5A())
        ->assertRedirect(route('admin.course-offerings.show', $offering));
});

it('menegakkan alur status dan menolak penghapusan jika presensi telah dicatat', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $session = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A())
        ->assertCreated()->json('data.id');
    $path = "/api/v1/course-offerings/{$offering->id}/sessions/{$session}";

    asAcademic($admin)->postJson("{$path}/status", ['status' => 'completed'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    asAcademic($admin)->postJson("{$path}/status", ['status' => 'open'])->assertOk()->assertJsonPath('data.status', 'open');

    $classSession = ClassSession::findOrFail($session);
    $student = makeStudentUser('231411100801');
    insertAttendance5A($classSession, $student->student->id, 'present', $admin->id);
    asAcademic($admin)->postJson("{$path}/status", ['status' => 'scheduled'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    asAcademic($admin)->deleteJson($path)
        ->assertUnprocessable()->assertJsonValidationErrors('class_session');

    asAcademic($admin)->postJson("{$path}/status", ['status' => 'completed'])
        ->assertOk()->assertJsonPath('data.status', 'completed');
    asAcademic($admin)->postJson("{$path}/status", ['status' => 'cancelled'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
    asAcademic($admin)->putJson($path, ['title' => 'Tidak boleh'])
        ->assertUnprocessable()->assertJsonValidationErrors('class_session');

    $rescheduledId = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A([
        'meeting_number' => 2,
        'start_at' => '2025-09-08 08:00:00',
        'end_at' => '2025-09-08 10:00:00',
    ]))->assertCreated()->json('data.id');
    $rescheduledPath = "/api/v1/course-offerings/{$offering->id}/sessions/{$rescheduledId}";
    asAcademic($admin)->postJson("{$rescheduledPath}/status", ['status' => 'open'])->assertOk();
    asAcademic($admin)->postJson("{$rescheduledPath}/status", ['status' => 'scheduled'])
        ->assertOk()->assertJsonPath('data.status', 'scheduled');

    $cancelledId = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A([
        'meeting_number' => 3,
        'start_at' => '2025-09-15 08:00:00',
        'end_at' => '2025-09-15 10:00:00',
    ]))->assertCreated()->json('data.id');
    $cancelledPath = "/api/v1/course-offerings/{$offering->id}/sessions/{$cancelledId}";
    asAcademic($admin)->postJson("{$cancelledPath}/status", ['status' => 'cancelled'])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
    asAcademic($admin)->postJson("{$cancelledPath}/status", ['status' => 'open'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('menolak jam yang tidak valid, waktu presensi terbalik, dan check-in tanpa jendela', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $path = "/api/v1/course-offerings/{$offering->id}/sessions";

    asAcademic($admin)->postJson($path, classSessionPayload5A([
        'end_at' => '2025-09-01 08:00:00',
    ]))->assertUnprocessable()->assertJsonValidationErrors('end_at');
    asAcademic($admin)->postJson($path, classSessionPayload5A([
        'attendance_open_at' => '2025-09-01 10:00:00',
        'attendance_close_at' => '2025-09-01 09:00:00',
    ]))->assertUnprocessable()->assertJsonValidationErrors('attendance_close_at');
    asAcademic($admin)->postJson($path, classSessionPayload5A([
        'attendance_mode' => 'self_checkin',
    ]))->assertUnprocessable()->assertJsonValidationErrors('attendance_open_at');
    asAcademic($admin)->postJson($path, classSessionPayload5A(['meeting_number' => 0]))
        ->assertUnprocessable()->assertJsonValidationErrors('meeting_number');
});

it('membuat pertemuan dari jadwal secara idempoten dan menyalin lokasi', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    classSessionSchedule5A($offering);
    classSessionSchedule5A($offering, [
        'day_of_week' => 3,
        'start_time' => '13:00',
        'end_time' => '15:00',
        'room' => 'Ruang 303',
        'meeting_link' => null,
    ]);
    $url = "/api/v1/course-offerings/{$offering->id}/sessions/generate";
    $range = ['start_date' => '2025-09-01', 'end_date' => '2025-09-10'];

    $generated = asAcademic($admin)->postJson($url, $range)
        ->assertCreated()
        ->assertJsonPath('meta.created_count', 4)
        ->assertJsonPath('meta.skipped_count', 0);

    expect($generated->json('data'))->toHaveCount(4);
    $this->assertDatabaseHas('class_sessions', [
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'room' => 'Ruang Jadwal',
        'meeting_link' => 'https://meeting.example.test/kelas',
    ]);
    $this->assertDatabaseHas('class_sessions', [
        'course_offering_id' => $offering->id,
        'meeting_number' => 2,
        'room' => 'Ruang 303',
        'meeting_link' => null,
    ]);

    asAcademic($admin)->postJson($url, $range)
        ->assertCreated()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.created_count', 0)
        ->assertJsonPath('meta.skipped_count', 4);
    expect(ClassSession::where('course_offering_id', $offering->id)->count())->toBe(4)
        ->and(DB::table('audit_logs')->where('action', 'class_session.generated')->count())->toBe(2);
});

it('menolak pembuatan lebih dari enam belas pertemuan dalam satu permintaan', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    classSessionSchedule5A($offering);

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions/generate", [
        'start_date' => '2025-08-04',
        'end_date' => '2025-11-24',
    ])->assertUnprocessable()->assertJsonValidationErrors('end_date');

    expect(ClassSession::where('course_offering_id', $offering->id)->exists())->toBeFalse();
});

it('menolak rentang di luar semester dan kelas yang tidak memiliki jadwal', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $url = "/api/v1/course-offerings/{$offering->id}/sessions/generate";

    asAcademic($admin)->postJson($url, [
        'start_date' => '2025-07-31',
        'end_date' => '2025-08-10',
    ])->assertUnprocessable()->assertJsonValidationErrors('start_date');
    asAcademic($admin)->postJson($url, [
        'start_date' => '2025-09-01',
        'end_date' => '2025-09-10',
    ])->assertUnprocessable()->assertJsonValidationErrors('schedules');
});

it('menolak nomor pertemuan yang sudah digunakan pada kelas yang sama', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $path = "/api/v1/course-offerings/{$offering->id}/sessions";
    asAcademic($admin)->postJson($path, classSessionPayload5A())->assertCreated();

    asAcademic($admin)->postJson($path, classSessionPayload5A([
        'title' => 'Nomor duplikat',
        'start_at' => '2025-09-08 08:00:00',
        'end_at' => '2025-09-08 10:00:00',
    ]))->assertUnprocessable()->assertJsonValidationErrors('meeting_number');
});

it('membolehkan mahasiswa aktif melihat pertemuan tanpa membocorkan kode presensi', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = classSessionLecturer5A($offering);
    $session = ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'title' => 'Check-in mahasiswa',
        'start_at' => '2025-09-01 08:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_open_at' => '2025-09-01 07:45:00',
        'attendance_close_at' => '2025-09-01 10:15:00',
        'attendance_mode' => 'self_checkin',
        'attendance_code' => 'RAHASIA8',
        'status' => 'open',
        'created_by' => $lecturer->id,
    ]);
    $student = makeStudentUser('231411100802');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $response = asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sessions")
        ->assertOk()->assertJsonPath('data.0.id', $session->id)->assertJsonMissing(['attendance_code']);

    expect(array_key_exists('attendance_code', $response->json('data.0')))->toBeFalse();
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()->assertSee('Pertemuan 1')->assertDontSee($session->attendance_code);
});

it('menampilkan persentase berdasarkan pertemuan selesai dan memberi peringatan di bawah ambang', function () {
    config(['lms.attendance.min_percentage' => 75]);
    $offering = classSessionOfferingFixture();
    $lecturer = classSessionLecturer5A($offering);
    $student = makeStudentUser('231411100803');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    $sessions = collect(['present', 'late', 'absent', 'excused'])->map(function (string $attendanceStatus, int $index) use ($offering, $lecturer, $student) {
        $session = ClassSession::create([
            'course_offering_id' => $offering->id,
            'meeting_number' => $index + 1,
            'start_at' => '2025-09-0'.($index + 1).' 08:00:00',
            'end_at' => '2025-09-0'.($index + 1).' 10:00:00',
            'status' => 'completed',
            'attendance_mode' => 'manual',
            'created_by' => $lecturer->id,
        ]);
        insertAttendance5A($session, $student->student->id, $attendanceStatus, $lecturer->id);

        return $session;
    });

    $offering->classSessions()->create([
        'meeting_number' => 5,
        'start_at' => '2025-09-05 08:00:00',
        'end_at' => '2025-09-05 10:00:00',
        'status' => 'cancelled',
        'attendance_mode' => 'manual',
        'created_by' => $lecturer->id,
    ]);

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('50.0% dari 4 pertemuan selesai')
        ->assertSee('di bawah ambang 75.0%')
        ->assertSee('Izin/sakit (excused) 1');
});

it('hanya dosen coordinator atau lecturer yang dapat mengelola dan asisten hanya dapat melihat', function () {
    $offering = classSessionOfferingFixture();
    $assistant = classSessionLecturer5A($offering, 'assistant');
    $path = "/api/v1/course-offerings/{$offering->id}/sessions";

    asAcademic($assistant)->getJson($path)->assertOk()->assertJsonCount(0, 'data');
    asAcademic($assistant)->postJson($path, classSessionPayload5A())->assertForbidden();
});

it('menolak pengelolaan pertemuan oleh dosen yang hanya ditugaskan di kelas lain', function () {
    $offering = classSessionOfferingFixture();
    $otherOffering = classSessionOfferingFixture();
    $otherLecturer = classSessionLecturer5A($otherOffering);
    $url = "/api/v1/course-offerings/{$offering->id}/sessions";

    asAcademic($otherLecturer)->postJson($url, classSessionPayload5A())->assertForbidden();
});

it('menolak Admin Prodi mengelola pertemuan kelas di luar scope', function () {
    $offering = classSessionOfferingFixture();
    $admin = makeAdminProdi(otherProgram(), 'session-outside-admin@trunojoyo.ac.id');

    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A())
        ->assertForbidden();
});

it('menolak mahasiswa mengelola pertemuan kelas', function () {
    $offering = classSessionOfferingFixture();
    $student = makeStudentUser('231411100804');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    asAcademic($student)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A())
        ->assertForbidden();
});

it('membuat kelas completed dan cancelled hanya dapat dilihat tanpa mutasi sesi', function (string $status) {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture($status);
    $session = ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'start_at' => '2025-09-01 08:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'status' => 'scheduled',
        'attendance_mode' => 'manual',
        'created_by' => $admin->id,
    ]);
    $sessionPath = "/api/v1/course-offerings/{$offering->id}/sessions/{$session->id}";

    asAcademic($admin)->getJson("/api/v1/course-offerings/{$offering->id}/sessions")->assertOk();
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sessions", classSessionPayload5A())
        ->assertForbidden();
    asAcademic($admin)->putJson($sessionPath, ['title' => 'Tidak boleh'])->assertForbidden();
    asAcademic($admin)->postJson("{$sessionPath}/status", ['status' => 'cancelled'])->assertForbidden();
    asAcademic($admin)->deleteJson($sessionPath)->assertForbidden();
})->with([
    'completed' => 'completed',
    'cancelled' => 'cancelled',
]);

it('membatasi admin prodi untuk mengelola sesi dalam lingkup prodinya', function () {
    $owned = classSessionOfferingFixture();
    $outside = classSessionOfferingFixture('active', otherProgram());
    $admin = makeAdminProdi(studyProgram(), 'session-owned-admin@trunojoyo.ac.id');
    $ownedPath = "/api/v1/course-offerings/{$owned->id}/sessions";
    $outsidePath = "/api/v1/course-offerings/{$outside->id}/sessions";

    asAcademic($admin)->postJson($ownedPath, classSessionPayload5A())->assertCreated();
    asAcademic($admin)->postJson($outsidePath, classSessionPayload5A())->assertForbidden();
});

it('menampilkan pertemuan kelas completed dan cancelled sebagai baca saja di halaman web', function (string $status) {
    $offering = classSessionOfferingFixture($status);
    $lecturer = classSessionLecturer5A($offering, 'lecturer');
    $session = ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'start_at' => '2025-09-01 08:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'status' => 'scheduled',
        'attendance_mode' => 'manual',
        'created_by' => $lecturer->id,
    ]);

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Pertemuan 1')
        ->assertDontSee('Tambah pertemuan')
        ->assertDontSee('Buat pertemuan dari jadwal');
})->with([
    'completed' => 'completed',
    'cancelled' => 'cancelled',
]);
