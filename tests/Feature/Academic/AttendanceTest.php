<?php

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\Academic\AttendanceService;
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

function attendanceLecturer5B(CourseOffering $offering, string $role = 'lecturer'): User
{
    static $sequence = 0;
    $sequence++;
    $user = makeLecturerUser('0856'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $user->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function attendanceSession5B(CourseOffering $offering, User $actor, array $overrides = []): ClassSession
{
    return ClassSession::create(array_replace([
        'course_offering_id' => $offering->id,
        'meeting_number' => 1,
        'title' => 'Presensi pertemuan',
        'start_at' => '2025-09-01 08:00:00',
        'end_at' => '2025-09-01 10:00:00',
        'attendance_mode' => 'manual',
        'status' => 'open',
        'created_by' => $actor->id,
    ], $overrides));
}

function attendanceEnrolledStudent5B(CourseOffering $offering, string $nim, string $status = 'active'): Student
{
    $user = makeStudentUser($nim);
    $student = $user->student;
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => $status,
    ]);

    return $student;
}

it('mengembalikan roster aktif terurut, terfilter, berhalaman, dan menyertakan presensi yang ada', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $students = collect(['231411100803', '231411100801', '231411100802'])
        ->map(fn (string $nim) => attendanceEnrolledStudent5B($offering, $nim));
    $dropped = attendanceEnrolledStudent5B($offering, '231411100800', 'dropped');
    Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $students[1]->id,
        'status' => 'late',
        'recorded_by' => $lecturer->id,
    ]);
    Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $dropped->id,
        'status' => 'present',
        'recorded_by' => $lecturer->id,
    ]);

    $response = asAcademic($lecturer)->getJson("/api/v1/sessions/{$session->id}/attendance?per_page=2");

    $response->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.nim', '231411100801')
        ->assertJsonPath('data.0.attendance.status', 'late')
        ->assertJsonPath('data.1.nim', '231411100802')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.summary.present', 0)
        ->assertJsonPath('meta.summary.unrecorded', 2);

    asAcademic($lecturer)->getJson("/api/v1/sessions/{$session->id}/attendance?q=803")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nim', '231411100803');
});

it('mencatat presensi beberapa peserta dan mengaudit nilai baru', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering, 'coordinator');
    $session = attendanceSession5B($offering, $lecturer);
    $first = attendanceEnrolledStudent5B($offering, '231411100811');
    $second = attendanceEnrolledStudent5B($offering, '231411100812');

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [
            ['student_id' => $first->id, 'status' => 'present', 'note' => 'Hadir tepat waktu'],
            ['student_id' => $second->id, 'status' => 'excused', 'note' => 'Surat izin diterima'],
        ],
    ])->assertOk()->assertJsonPath('data.recorded_count', 2);

    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $first->id,
        'status' => 'present',
        'notes' => 'Hadir tepat waktu',
        'recorded_by' => $lecturer->id,
    ]);
    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $second->id,
        'status' => 'excused',
    ]);
    expect(DB::table('audit_logs')->where('action', 'attendance.recorded')->count())->toBe(2);
});

it('membatalkan seluruh penyimpanan bila ada peserta yang bukan enrollment aktif', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $active = attendanceEnrolledStudent5B($offering, '231411100821');
    $dropped = attendanceEnrolledStudent5B($offering, '231411100822', 'dropped');

    $response = asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [
            ['student_id' => $active->id, 'status' => 'present'],
            ['student_id' => $dropped->id, 'status' => 'absent'],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('entries.1.student_id');
    expect($response->json('errors')['entries.1.student_id'][0])
        ->toBe('Baris 2: mahasiswa bukan peserta aktif pada kelas ini.');

    $this->assertDatabaseMissing('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $active->id,
    ]);
});

it('membatalkan seluruh penyimpanan bila satu peserta tidak terdaftar di kelas', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $active = attendanceEnrolledStudent5B($offering, '231411100831');
    $notEnrolled = makeStudentUser('231411100832')->student;

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [
            ['student_id' => $active->id, 'status' => 'present'],
            ['student_id' => $notEnrolled->id, 'status' => 'late'],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('entries.1.student_id');

    $this->assertDatabaseMissing('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $active->id,
    ]);
});

it('menolak status presensi di luar CHECK skema tanpa menyimpan baris lain', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $first = attendanceEnrolledStudent5B($offering, '231411100841');
    $second = attendanceEnrolledStudent5B($offering, '231411100842');

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [
            ['student_id' => $first->id, 'status' => 'present'],
            ['student_id' => $second->id, 'status' => 'hadir'],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('entries.1.status')
        ->assertJsonFragment(['entries.1.status' => ['Baris 2: status presensi tidak valid.']]);

    $this->assertDatabaseMissing('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $first->id,
    ]);
});

it('menandai peserta aktif yang belum tercatat tanpa menimpa presensi yang ada', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $recorded = attendanceEnrolledStudent5B($offering, '231411100851');
    $missing = attendanceEnrolledStudent5B($offering, '231411100852');
    Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $recorded->id,
        'status' => 'late',
        'notes' => 'Datang terlambat',
        'recorded_by' => $lecturer->id,
    ]);

    asAcademic($lecturer)->postJson("/api/v1/sessions/{$session->id}/attendance/mark-all-present")
        ->assertOk()
        ->assertJsonPath('data.recorded_count', 1)
        ->assertJsonPath('meta.summary.present', 1)
        ->assertJsonPath('meta.summary.late', 1);

    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $recorded->id,
        'status' => 'late',
        'notes' => 'Datang terlambat',
    ]);
    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $missing->id,
        'status' => 'present',
        'recorded_by' => $lecturer->id,
    ]);
    expect(DB::table('audit_logs')->where('action', 'attendance.recorded')->count())->toBe(1);
});

it('menolak pencatatan presensi pada pertemuan yang dibatalkan', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer, ['status' => 'cancelled']);
    $student = attendanceEnrolledStudent5B($offering, '231411100861');

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [['student_id' => $student->id, 'status' => 'present']],
    ])->assertUnprocessable()->assertJsonValidationErrors('class_session')
        ->assertJsonPath('errors.class_session.0', 'Presensi tidak dapat dicatat pada pertemuan yang dibatalkan.');

    $this->assertDatabaseMissing('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $student->id,
    ]);
});

it('mengizinkan koreksi presensi pertemuan selesai dan mencatat nilai lama serta baru', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering, 'coordinator');
    $session = attendanceSession5B($offering, $lecturer, ['status' => 'completed']);
    $student = attendanceEnrolledStudent5B($offering, '231411100871');
    $attendance = Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'absent',
        'notes' => 'Belum ada keterangan',
        'recorded_by' => $lecturer->id,
    ]);

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => [['student_id' => $student->id, 'status' => 'late', 'note' => 'Koreksi dosen']],
    ])->assertOk()->assertJsonPath('data.recorded_count', 1);

    $this->assertDatabaseHas('attendances', [
        'id' => $attendance->id,
        'status' => 'late',
        'notes' => 'Koreksi dosen',
        'recorded_by' => $lecturer->id,
    ]);
    $audit = DB::table('audit_logs')->where('action', 'attendance.corrected')->first();
    expect(json_decode($audit->old_values, true)['status'])->toBe('absent')
        ->and(json_decode($audit->new_values, true)['status'])->toBe('late')
        ->and(json_decode($audit->old_values, true)['notes'])->toBe('Belum ada keterangan')
        ->and(json_decode($audit->new_values, true)['notes'])->toBe('Koreksi dosen');
});

it('mempertahankan riwayat presensi setelah enrollment dropped dan menghilangkannya dari roster', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $student = attendanceEnrolledStudent5B($offering, '231411100881');
    $attendance = Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'present',
        'recorded_by' => $lecturer->id,
    ]);
    $student->enrollments()->where('course_offering_id', $offering->id)->update(['status' => 'dropped']);

    asAcademic($lecturer)->getJson("/api/v1/sessions/{$session->id}/attendance")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->assertModelExists($attendance);
});

it('menampilkan halaman presensi untuk dosen dengan status per baris dan aksi selesai', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering, 'lecturer');
    $session = attendanceSession5B($offering, $lecturer);
    $student = attendanceEnrolledStudent5B($offering, '231411100891');

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/pertemuan/{$session->id}/presensi")
        ->assertOk()
        ->assertSee($student->nim)
        ->assertSee('Tandai semua hadir')
        ->assertSee('Simpan presensi')
        ->assertSee('Tandai pertemuan selesai')
        ->assertSee('Belum disimpan');

    $this->actingAs($lecturer)->put("/kelas-saya/{$offering->id}/pertemuan/{$session->id}/presensi", [
        'entries' => [['student_id' => $student->id, 'status' => 'present', 'note' => '']],
    ])->assertRedirect();

    $this->assertDatabaseHas('attendances', [
        'class_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'present',
    ]);

    $admin = makeAdminProdi(studyProgram(), 'attendance-in-scope-admin@trunojoyo.ac.id');
    $this->actingAs($admin)->get("/admin/kelas/{$offering->id}/pertemuan/{$session->id}/presensi")
        ->assertOk()
        ->assertSee($student->nim);
});

it('membatasi pencatatan maksimal 200 entri per permintaan', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $entries = collect(range(1, 201))
        ->map(fn () => ['student_id' => (string) Str::uuid(), 'status' => 'present'])
        ->all();

    asAcademic($lecturer)->putJson("/api/v1/sessions/{$session->id}/attendance", [
        'entries' => $entries,
    ])->assertUnprocessable()->assertJsonValidationErrors('entries');

    $this->assertDatabaseMissing('attendances', ['class_session_id' => $session->id]);
});

it('menolak presensi melalui API untuk asisten', function () {
    $offering = classSessionOfferingFixture();
    $assistant = attendanceLecturer5B($offering, 'assistant');
    $session = attendanceSession5B($offering, $assistant);

    asAcademic($assistant)->getJson("/api/v1/sessions/{$session->id}/attendance")->assertForbidden();
});

it('menolak presensi melalui API untuk dosen kelas lain', function () {
    $offering = classSessionOfferingFixture();
    $otherOffering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($otherOffering);
    $session = attendanceSession5B($offering, $lecturer);

    asAcademic($lecturer)->getJson("/api/v1/sessions/{$session->id}/attendance")->assertForbidden();
});

it('menolak presensi melalui API untuk Admin Prodi di luar scope', function () {
    $offering = classSessionOfferingFixture();
    $sessionOwner = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $sessionOwner);
    $admin = makeAdminProdi(otherProgram(), 'attendance-outside-admin@trunojoyo.ac.id');

    asAcademic($admin)->getJson("/api/v1/sessions/{$session->id}/attendance")->assertForbidden();
});

it('menolak presensi melalui API untuk mahasiswa', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    $studentUser = makeStudentUser('231411100899');
    $studentUser->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $studentUser->student->id,
        'status' => 'active',
    ]);

    asAcademic($studentUser)->getJson("/api/v1/sessions/{$session->id}/attendance")->assertForbidden();
});

it('menjaga jumlah query roster tetap walau jumlah peserta bertambah', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceLecturer5B($offering);
    $session = attendanceSession5B($offering, $lecturer);
    attendanceEnrolledStudent5B($offering, '231411100901');
    $service = app(AttendanceService::class);

    $service->rosterFor($session, [], $lecturer);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $service->rosterFor($session, [], $lecturer);
    $oneStudentQueries = count(DB::getQueryLog());

    attendanceEnrolledStudent5B($offering, '231411100902');
    attendanceEnrolledStudent5B($offering, '231411100903');
    DB::flushQueryLog();
    $service->rosterFor($session, [], $lecturer);
    $threeStudentQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($threeStudentQueries)->toBe($oneStudentQueries);
});
