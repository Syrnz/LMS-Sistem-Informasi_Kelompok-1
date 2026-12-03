<?php

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

function selfCheckinManager5C(CourseOffering $offering): User
{
    static $sequence = 0;
    $sequence++;
    $user = makeLecturerUser('0857'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $user->assignRole('dosen');
    $offering->offeringLecturers()->create([
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);

    return $user;
}

function selfCheckinStudent5C(CourseOffering $offering, string $nim, string $status = 'active'): User
{
    $user = makeStudentUser($nim);
    $user->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $user->student->id,
        'status' => $status,
    ]);

    return $user;
}

function selfCheckinSession5C(
    CourseOffering $offering,
    User $creator,
    int $meetingNumber = 1,
    array $overrides = [],
): ClassSession {
    return ClassSession::create(array_replace([
        'course_offering_id' => $offering->id,
        'meeting_number' => $meetingNumber,
        'title' => 'Pertemuan check-in',
        'start_at' => '2025-09-01 09:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_open_at' => '2025-09-01 09:00:00',
        'attendance_close_at' => '2025-09-01 09:45:00',
        'attendance_mode' => 'self_checkin',
        'attendance_code' => 'K7MNP2',
        'status' => 'open',
        'created_by' => $creator->id,
    ], $overrides));
}

function selfCheckinApiPath5C(CourseOffering $offering, ClassSession $session): string
{
    return "/api/v1/my-classes/{$offering->id}/sessions/{$session->id}/check-in";
}

it('menghasilkan kode saat mode berubah, membuka jendela, menutup pada detik yang sama, lalu membersihkan mode manual', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $session = ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'start_at' => '2025-09-01 09:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_mode' => 'manual',
        'status' => 'scheduled',
        'created_by' => $admin->id,
    ]);
    Carbon::setTestNow('2025-09-01 09:00:00');
    $adminToken = $admin->createToken('self-checkin-test')->plainTextToken;

    $this->withToken($adminToken)->putJson("/api/v1/course-offerings/{$offering->id}/sessions/{$session->id}", [
        'attendance_mode' => 'self_checkin',
    ])->assertOk()
        ->assertJsonPath('data.attendance_mode', 'self_checkin');
    $code = $session->fresh()->attendance_code;
    expect($code)->toMatch('/^[A-HJ-KM-NP-Z2-9]{6}$/');

    $this->withToken($adminToken)->postJson("/api/v1/sessions/{$session->id}/attendance/open", [
        'duration_minutes' => 15,
    ])->assertOk()->assertJsonPath('data.status', 'open');
    $session->refresh();
    expect($session->attendance_close_at->greaterThan($session->attendance_open_at))->toBeTrue()
        ->and($session->attendance_open_at->diffInMinutes($session->attendance_close_at))->toBe(15.0);

    $this->withToken($adminToken)->postJson("/api/v1/sessions/{$session->id}/attendance/close")
        ->assertOk()->assertJsonPath('data.status', 'open');
    $session->refresh();
    expect($session->attendance_close_at->greaterThan($session->attendance_open_at))->toBeTrue()
        ->and($session->attendance_open_at->diffInSeconds($session->attendance_close_at))->toBe(1.0);

    $this->withToken($adminToken)->putJson("/api/v1/sessions/{$session->id}/attendance/mode", ['mode' => 'manual'])
        ->assertOk()->assertJsonPath('data.attendance_mode', 'manual');
    $this->assertDatabaseHas('class_sessions', [
        'id' => $session->id,
        'attendance_mode' => 'manual',
        'attendance_code' => null,
        'attendance_open_at' => null,
        'attendance_close_at' => null,
    ]);
    expect(DB::table('audit_logs')->where('action', 'class_session.attendance_opened')->exists())->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'class_session.attendance_closed')->exists())->toBeTrue();
});

it('menolak mode manual, jendela melewati toleransi, dan penutupan sebelum waktu buka', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $session = selfCheckinSession5C($offering, $admin, overrides: [
        'status' => 'scheduled',
        'attendance_open_at' => null,
        'attendance_close_at' => null,
    ]);
    Carbon::setTestNow('2025-09-01 09:00:00');

    $manual = ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => 2,
        'start_at' => '2025-09-01 09:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_mode' => 'manual',
        'status' => 'scheduled',
        'created_by' => $admin->id,
    ]);
    asAcademic($admin)->postJson("/api/v1/sessions/{$manual->id}/attendance/open")
        ->assertUnprocessable()
        ->assertJsonPath('errors.attendance_mode.0', 'Check-in tidak dapat dibuka pada mode presensi manual.');

    asAcademic($admin)->postJson("/api/v1/sessions/{$session->id}/attendance/open", [
        'close_at' => '2025-09-01 10:31:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('close_at');

    asAcademic($admin)->postJson("/api/v1/sessions/{$session->id}/attendance/open", [
        'close_at' => '2025-09-01 08:59:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('close_at');
});

it('menolak perubahan mode, membuka, menutup, dan mengganti kode pada pertemuan final', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $session = selfCheckinSession5C($offering, $admin, overrides: ['status' => 'completed']);

    asAcademic($admin)->putJson("/api/v1/sessions/{$session->id}/attendance/mode", ['mode' => 'manual'])
        ->assertUnprocessable();
    asAcademic($admin)->postJson("/api/v1/sessions/{$session->id}/attendance/open")
        ->assertUnprocessable();
    asAcademic($admin)->postJson("/api/v1/sessions/{$session->id}/attendance/close")
        ->assertUnprocessable();
    asAcademic($admin)->postJson("/api/v1/sessions/{$session->id}/attendance/regenerate-code")
        ->assertUnprocessable();

    $this->assertDatabaseHas('class_sessions', [
        'id' => $session->id,
        'status' => 'completed',
        'attendance_mode' => 'self_checkin',
        'attendance_code' => 'K7MNP2',
    ]);
});

it('membatasi aksi check-in untuk pengelola kelas yang berwenang', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $assistant = makeLecturerUser('0857999901');
    $assistant->assignRole('dosen');
    $offering->offeringLecturers()->create([
        'lecturer_id' => $assistant->lecturer->id,
        'teaching_role' => 'assistant',
    ]);
    $otherOffering = classSessionOfferingFixture();
    $otherLecturer = selfCheckinManager5C($otherOffering);
    $outsideAdmin = makeAdminProdi(otherProgram(), 'self-checkin-outside-admin@trunojoyo.ac.id');
    $student = selfCheckinStudent5C($offering, '231411101099');
    $session = selfCheckinSession5C($offering, $manager);
    $assistantToken = $assistant->createToken('manager-action-test')->plainTextToken;
    $otherLecturerToken = $otherLecturer->createToken('manager-action-test')->plainTextToken;
    $adminToken = $outsideAdmin->createToken('manager-action-test')->plainTextToken;
    $studentToken = $student->createToken('manager-action-test')->plainTextToken;

    $this->withToken($assistantToken)->postJson("/api/v1/sessions/{$session->id}/attendance/close")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($otherLecturerToken)->postJson("/api/v1/sessions/{$session->id}/attendance/regenerate-code")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($adminToken)->postJson("/api/v1/sessions/{$session->id}/attendance/open")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($studentToken)->putJson("/api/v1/sessions/{$session->id}/attendance/mode", ['mode' => 'manual'])
        ->assertForbidden();
});

it('mencatat check-in mahasiswa aktif dengan kode yang dinormalisasi dan mengaudit keberhasilan', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101001');
    $session = selfCheckinSession5C($offering, $manager);
    Carbon::setTestNow('2025-09-01 09:30:00');

    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => '  k7mnp2  '])
        ->assertOk()
        ->assertJsonPath('data.message', 'Presensi berhasil dicatat.')
        ->assertJsonPath('data.already_recorded', false);

    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $student->student->id,
        'status' => 'present',
        'recorded_by' => $student->id,
    ]);
    expect(DB::table('audit_logs')->where('action', 'attendance.self_checkin')->count())->toBe(1)
        ->and(Attendance::where('class_session_id', $session->id)->count())->toBe(1);
});

it('menggunakan pesan yang sama untuk kode check-in yang salah', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101002');
    $session = selfCheckinSession5C($offering, $manager);
    Carbon::setTestNow('2025-09-01 09:30:00');

    $first = asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'WRONG1'])
        ->assertUnprocessable();
    $second = asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'BADBAD'])
        ->assertUnprocessable();

    expect($first->json('errors.code.0'))->toBe('Kode presensi tidak sesuai.')
        ->and($second->json('errors.code.0'))->toBe('Kode presensi tidak sesuai.');
    $this->assertDatabaseMissing('attendances', ['class_session_id' => $session->id]);
});

it('menolak check-in sebelum dan sesudah jendela, sebelum dibuka, dan pada mode manual', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101003');
    $session = selfCheckinSession5C($offering, $manager);

    Carbon::setTestNow('2025-09-01 08:59:59');
    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.class_session.0', 'Presensi belum dibuka.');

    Carbon::setTestNow('2025-09-01 09:45:01');
    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.class_session.0', 'Presensi sudah ditutup.');

    $session->update([
        'status' => 'scheduled',
        'attendance_open_at' => null,
        'attendance_close_at' => null,
    ]);
    Carbon::setTestNow('2025-09-01 09:30:00');
    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.class_session.0', 'Presensi belum dibuka.');

    $session->update(['status' => 'open', 'attendance_mode' => 'manual']);
    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.class_session.0', 'Pertemuan ini tidak menggunakan check-in mandiri.');
});

it('menolak mahasiswa yang tidak terdaftar atau enrollment-nya tidak aktif dan kelas yang tidak aktif', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $session = selfCheckinSession5C($offering, $manager);
    $notEnrolled = makeStudentUser('231411101004');
    $notEnrolled->assignRole('mahasiswa');
    $dropped = selfCheckinStudent5C($offering, '231411101005', 'dropped');
    $notEnrolledToken = $notEnrolled->createToken('check-in')->plainTextToken;
    $droppedToken = $dropped->createToken('check-in')->plainTextToken;

    $this->withToken($notEnrolledToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertForbidden();
    $this->withToken($droppedToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertForbidden();

    $inactiveOffering = classSessionOfferingFixture('completed');
    $inactiveManager = selfCheckinManager5C($inactiveOffering);
    $inactiveStudent = selfCheckinStudent5C($inactiveOffering, '231411101006');
    $inactiveSession = selfCheckinSession5C($inactiveOffering, $inactiveManager);
    $inactiveStudentToken = $inactiveStudent->createToken('check-in')->plainTextToken;
    $this->withToken($inactiveStudentToken)->postJson(selfCheckinApiPath5C($inactiveOffering, $inactiveSession), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.class_session.0', 'Check-in hanya tersedia saat kelas berstatus aktif.');
});

it('menolak sesi milik kelas lain dengan 404', function () {
    $firstOffering = classSessionOfferingFixture();
    $secondOffering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($firstOffering);
    $student = selfCheckinStudent5C($secondOffering, '231411101007');
    $session = selfCheckinSession5C($firstOffering, $manager);

    asAcademic($student)->postJson(selfCheckinApiPath5C($secondOffering, $session), ['code' => 'K7MNP2'])
        ->assertNotFound();
});

it('mempertahankan presensi dosen dan menjadikan check-in ulang idempoten', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101008');
    $session = selfCheckinSession5C($offering, $manager);
    $attendance = Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $student->student->id,
        'status' => 'excused',
        'notes' => 'Izin disetujui dosen',
        'recorded_by' => $manager->id,
    ]);
    Carbon::setTestNow('2025-09-01 09:30:00');

    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertOk()->assertJsonPath('data.message', 'Presensi Anda sudah tercatat.');
    asAcademic($student)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertOk()->assertJsonPath('data.already_recorded', true);

    $this->assertDatabaseHas('attendances', [
        'id' => $attendance->id,
        'status' => 'excused',
        'notes' => 'Izin disetujui dosen',
        'recorded_by' => $manager->id,
    ]);
    expect(Attendance::where('class_session_id', $session->id)->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'attendance.self_checkin')->count())->toBe(0);
});

it('membatasi lima percobaan per pengguna dan per pertemuan dengan respons 429', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101009');
    $otherStudent = selfCheckinStudent5C($offering, '231411101010');
    $session = selfCheckinSession5C($offering, $manager);
    $otherSession = selfCheckinSession5C($offering, $manager, 2);
    Carbon::setTestNow('2025-09-01 09:30:00');
    $studentToken = $student->createToken('check-in')->plainTextToken;
    $otherStudentToken = $otherStudent->createToken('check-in')->plainTextToken;

    foreach (range(1, 5) as $attempt) {
        $this->withToken($studentToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'WRONG1'])
            ->assertUnprocessable();
    }

    $this->withToken($studentToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'WRONG1'])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Terlalu banyak percobaan check-in. Coba kembali beberapa saat lagi.');
    Auth::forgetGuards();
    $this->withToken($otherStudentToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'WRONG1'])
        ->assertUnprocessable();
    $this->withToken($studentToken)->postJson(selfCheckinApiPath5C($offering, $otherSession), ['code' => 'WRONG1'])
        ->assertUnprocessable();

    expect(DB::table('audit_logs')->where('action', 'attendance.checkin_rate_limited')->count())->toBe(1);
});

it('mengganti kode tanpa mengubah jendela dan menolak kode lama', function () {
    $admin = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101011');
    $session = selfCheckinSession5C($offering, $manager);
    Carbon::setTestNow('2025-09-01 09:30:00');
    $oldOpenAt = $session->attendance_open_at->toISOString();
    $oldCloseAt = $session->attendance_close_at->toISOString();
    $adminToken = $admin->createToken('self-checkin-test')->plainTextToken;
    $studentToken = $student->createToken('check-in')->plainTextToken;

    $this->withToken($adminToken)->postJson("/api/v1/sessions/{$session->id}/attendance/regenerate-code")->assertOk();
    $session->refresh();
    $newCode = $session->attendance_code;
    expect($newCode)->not->toBe('K7MNP2')
        ->and($session->attendance_open_at->toISOString())->toBe($oldOpenAt)
        ->and($session->attendance_close_at->toISOString())->toBe($oldCloseAt);

    $audit = DB::table('audit_logs')->where('action', 'class_session.code_regenerated')->first();
    expect($audit->old_values)->not->toContain('K7MNP2')
        ->and($audit->new_values)->not->toContain($newCode);

    Auth::forgetGuards();
    $this->withToken($studentToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => 'K7MNP2'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.code.0', 'Kode presensi tidak sesuai.');
    $this->withToken($studentToken)->postJson(selfCheckinApiPath5C($offering, $session), ['code' => $newCode])
        ->assertOk()->assertJsonPath('data.already_recorded', false);
});

it('tidak menampilkan kode presensi pada halaman atau daftar API mahasiswa', function () {
    $offering = classSessionOfferingFixture();
    $manager = selfCheckinManager5C($offering);
    $student = selfCheckinStudent5C($offering, '231411101012');
    $session = selfCheckinSession5C($offering, $manager);

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Check-in mandiri')
        ->assertDontSee('K7MNP2');
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sessions")
        ->assertOk()
        ->assertJsonMissingPath('data.0.attendance_code');
});
