<?php

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\User;
use App\Services\Academic\AttendanceReportService;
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

function attendanceReportLecturer5C(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $user = makeLecturerUser('0858'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $user->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function attendanceReportStudent5C(CourseOffering $offering, string $nim, string $status = 'active'): User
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

function attendanceReportSession5C(CourseOffering $offering, User $creator, int $number, string $status): ClassSession
{
    return ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => $number,
        'title' => "Pertemuan {$number}",
        'start_at' => "2025-09-0{$number} 09:00:00",
        'end_at' => "2025-09-0{$number} 10:00:00",
        'attendance_mode' => 'manual',
        'status' => $status,
        'created_by' => $creator->id,
    ]);
}

it('menghitung rekap kelas hanya dari pertemuan selesai dan menandai riwayat peserta dropped', function () {
    config(['lms.attendance.min_percentage' => 75]);
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceReportLecturer5C($offering);
    $active = attendanceReportStudent5C($offering, '231411102001');
    $dropped = attendanceReportStudent5C($offering, '231411102002', 'dropped');
    $empty = attendanceReportStudent5C($offering, '231411102003');
    $first = attendanceReportSession5C($offering, $lecturer, 1, 'completed');
    $second = attendanceReportSession5C($offering, $lecturer, 2, 'completed');
    $third = attendanceReportSession5C($offering, $lecturer, 3, 'completed');
    $cancelled = attendanceReportSession5C($offering, $lecturer, 4, 'cancelled');
    $scheduled = attendanceReportSession5C($offering, $lecturer, 5, 'scheduled');

    foreach ([
        [$first, $active, 'present'],
        [$second, $active, 'late'],
        [$third, $active, 'excused'],
        [$first, $dropped, 'absent'],
        [$cancelled, $active, 'present'],
        [$scheduled, $active, 'present'],
    ] as [$session, $student, $status]) {
        Attendance::create([
            'class_session_id' => $session->id,
            'student_id' => $student->student->id,
            'status' => $status,
            'recorded_by' => $lecturer->id,
        ]);
    }

    $report = asAcademic($lecturer)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report?per_page=10")
        ->assertOk()
        ->assertJsonPath('meta.completed_sessions', 3)
        ->assertJsonPath('meta.total', 3);

    $report->assertJsonPath('data.0.nim', '231411102001')
        ->assertJsonPath('data.0.counts.present', 1)
        ->assertJsonPath('data.0.counts.late', 1)
        ->assertJsonPath('data.0.counts.excused', 1)
        ->assertJsonPath('data.0.counts.unrecorded', 0)
        ->assertJsonPath('data.0.percentage', 66.7)
        ->assertJsonPath('data.0.below_minimum', true)
        ->assertJsonPath('data.1.enrollment_status', 'dropped')
        ->assertJsonPath('data.1.counts.absent', 1)
        ->assertJsonPath('data.1.counts.unrecorded', 2)
        ->assertJsonPath('data.1.percentage', 0)
        ->assertJsonPath('data.2.counts.unrecorded', 3);
});

it('mengembalikan tanda strip untuk penyebut nol dan menampilkan halaman rekap dosen', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceReportLecturer5C($offering);
    $student = attendanceReportStudent5C($offering, '231411102011');

    asAcademic($lecturer)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")
        ->assertOk()
        ->assertJsonPath('meta.completed_sessions', 0)
        ->assertJsonPath('data.0.percentage', null)
        ->assertJsonPath('data.0.below_minimum', false);

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}/rekap-presensi")
        ->assertOk()
        ->assertSee($student->student->nim)
        ->assertSee('Persentase dihitung')
        ->assertSee('Unduh CSV');
});

it('mengizinkan pengelola melihat rekap setelah kelas selesai', function () {
    $offering = classSessionOfferingFixture('completed');
    $lecturer = attendanceReportLecturer5C($offering);

    asAcademic($lecturer)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")
        ->assertOk()
        ->assertJsonPath('meta.completed_sessions', 0);
});

it('menampilkan riwayat mahasiswa sendiri tanpa parameter identitas mahasiswa', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceReportLecturer5C($offering);
    $student = attendanceReportStudent5C($offering, '231411102021');
    $otherStudent = attendanceReportStudent5C($offering, '231411102022');
    $completed = attendanceReportSession5C($offering, $lecturer, 1, 'completed');
    $unrecorded = attendanceReportSession5C($offering, $lecturer, 2, 'completed');
    $open = attendanceReportSession5C($offering, $lecturer, 3, 'open');
    Attendance::create([
        'class_session_id' => $completed->id,
        'student_id' => $student->student->id,
        'status' => 'late',
        'recorded_by' => $lecturer->id,
    ]);
    Attendance::create([
        'class_session_id' => $completed->id,
        'student_id' => $otherStudent->student->id,
        'status' => 'present',
        'recorded_by' => $lecturer->id,
    ]);
    Attendance::create([
        'class_session_id' => $open->id,
        'student_id' => $student->student->id,
        'status' => 'present',
        'recorded_by' => $lecturer->id,
    ]);

    $response = asAcademic($student)->getJson("/api/v1/my-classes/{$offering->id}/attendance")
        ->assertOk()
        ->assertJsonPath('data.percentage', 50)
        ->assertJsonPath('data.completed_sessions', 2)
        ->assertJsonPath('data.counts.late', 1)
        ->assertJsonPath('data.counts.unrecorded', 1)
        ->assertJsonCount(2, 'data.sessions');

    expect($response->json('data.sessions.0.attendance_status'))->toBe('late')
        ->and($response->json('data.sessions.1.attendance_status'))->toBeNull()
        ->and($response->json())->not->toHaveKey('student_id');

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/riwayat-presensi")
        ->assertOk()
        ->assertSee('Riwayat pertemuan selesai')
        ->assertSee('Terlambat');
});

it('menolak rekap kelas untuk mahasiswa dan pengajar yang bukan pengampu', function () {
    $offering = classSessionOfferingFixture();
    $owner = attendanceReportLecturer5C($offering);
    $student = attendanceReportStudent5C($offering, '231411102031');
    $otherOffering = classSessionOfferingFixture();
    $otherLecturer = attendanceReportLecturer5C($otherOffering);
    $assistant = attendanceReportLecturer5C($offering, 'assistant');
    $outsideAdmin = makeAdminProdi(otherProgram(), 'attendance-report-outside@trunojoyo.ac.id');
    $studentToken = $student->createToken('attendance-report-test')->plainTextToken;
    $otherLecturerToken = $otherLecturer->createToken('attendance-report-test')->plainTextToken;
    $assistantToken = $assistant->createToken('attendance-report-test')->plainTextToken;
    $adminToken = $outsideAdmin->createToken('attendance-report-test')->plainTextToken;

    $this->withToken($studentToken)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($otherLecturerToken)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($assistantToken)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")->assertForbidden();
    Auth::forgetGuards();
    $this->withToken($adminToken)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report")->assertForbidden();
    expect($owner->can('manageSessions', $offering))->toBeTrue();
});

it('menjaga jumlah query rekap tetap meski jumlah mahasiswa bertambah', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceReportLecturer5C($offering);
    attendanceReportStudent5C($offering, '231411102041');
    $service = app(AttendanceReportService::class);

    $service->forOffering($offering, [], $lecturer);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $service->forOffering($offering, [], $lecturer);
    $oneStudentQueries = count(DB::getQueryLog());

    attendanceReportStudent5C($offering, '231411102042');
    attendanceReportStudent5C($offering, '231411102043');
    DB::flushQueryLog();
    $service->forOffering($offering, [], $lecturer);
    $threeStudentQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($threeStudentQueries)->toBe($oneStudentQueries);
});

it('mengekspor CSV bertanda BOM, dipisah titik koma, aman dari formula, dan hanya untuk pengelola', function () {
    $offering = classSessionOfferingFixture();
    $lecturer = attendanceReportLecturer5C($offering);
    $names = ['=1+1', '+SUM(1;1)', '-2+2', '@SUM(A1:A2)', "\t=1+1", "\r=1+1"];
    foreach ($names as $index => $name) {
        $student = attendanceReportStudent5C($offering, '23141110205'.($index + 1));
        $student->student->update(['full_name' => $name]);
    }

    $response = asAcademic($lecturer)->get("/api/v1/course-offerings/{$offering->id}/attendance/report.csv")
        ->assertOk()
        ->assertDownload();
    $csv = $response->streamedContent();

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($csv)->toContain("'=1+1")
        ->and($csv)->toContain("'+SUM(1;1)")
        ->and($csv)->toContain("'-2+2")
        ->and($csv)->toContain("'@SUM(A1:A2)")
        ->and($csv)->toContain("'\t=1+1")
        ->and($csv)->toContain("'\r=1+1")
        ->and($response->headers->get('content-disposition'))->not->toContain('/');

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, substr($csv, 3));
    rewind($stream);
    $header = fgetcsv($stream, 0, ';', '"', '');
    fclose($stream);
    expect($header)->toContain('NIM')->toContain('Persentase');

});

it('menolak ekspor CSV untuk mahasiswa', function () {
    $offering = classSessionOfferingFixture();
    $student = attendanceReportStudent5C($offering, '231411102099');

    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/attendance/report.csv")
        ->assertForbidden();
});
