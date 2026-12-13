<?php

use App\Services\Academic\AttendanceReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

require_once __DIR__.'/HubTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('mahasiswa hanya melihat kelas aktif yang diikuti dengan angka sesuai riwayat presensi', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $student = hubStudent('231000000011', $si);
    $other = hubStudent('231000000012', $si);

    $mine = hubOffering($si, ['code' => 'MINE101', 'name' => 'Kelas Saya Aktif']);
    $dropped = hubOffering($si, ['code' => 'DROP101', 'name' => 'Kelas Mundur']);
    $draft = hubOffering($si, ['code' => 'DRAF101', 'name' => 'Kelas Draf', 'status' => 'draft']);
    $foreign = hubOffering($si, ['code' => 'FORE101', 'name' => 'Kelas Orang Lain']);
    rptEnroll($mine, $student->student);
    rptEnroll($dropped, $student->student, 'dropped');
    rptEnroll($draft, $student->student);
    rptEnroll($foreign, $other->student);

    // 4 pertemuan selesai: hadir 2, terlambat 1, alfa 1 => (2+1)/4 = 75%.
    foreach ([1 => 'present', 2 => 'present', 3 => 'late', 4 => 'absent'] as $number => $status) {
        rptAttend(rptSession($mine, $number, 'completed'), $student->student, $status);
    }

    $response = rptWeb($student, '/presensi')->assertOk()
        ->assertSee('MINE101')->assertSee('Kelas Saya Aktif')
        ->assertDontSee('DROP101')->assertDontSee('DRAF101')->assertDontSee('FORE101')
        ->assertSee(route('my-classes.my-attendance.show', $mine), false);

    $row = collect($response->viewData('classes'))->firstWhere('offering_id', $mine->id);
    $report = app(AttendanceReportService::class)->forStudent($mine, $student);

    expect($row['percentage'])->toEqual($report['percentage'])->toEqual(75)
        ->and($row['counts']['present'])->toBe(2)
        ->and($row['counts']['late'])->toBe(1)
        ->and($row['counts']['absent'])->toBe(1);
});

it('menandai presensi dibuka hanya pada kelas yang benar', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $student = hubStudent('231000000013', $si);
    $openOffering = hubOffering($si, ['code' => 'OPEN101']);
    $closedOffering = hubOffering($si, ['code' => 'SHUT101']);
    rptEnroll($openOffering, $student->student);
    rptEnroll($closedOffering, $student->student);

    $now = Carbon::now('UTC');
    hubSession($openOffering, 1, 'open', $now->copy()->subMinutes(10), [
        'attendance_mode' => 'self_checkin',
        'attendance_code' => 'ABC123',
        'attendance_open_at' => $now->copy()->subMinutes(5),
        'attendance_close_at' => $now->copy()->addMinutes(30),
    ]);
    hubSession($closedOffering, 1, 'scheduled', $now->copy()->addDays(2));

    $response = rptWeb($student, '/presensi')->assertOk()->assertSee('Presensi dibuka');
    $rows = collect($response->viewData('classes'))->keyBy('offering_id');

    expect($rows[$openOffering->id]['open_session'])->not->toBeNull()
        ->and($rows[$closedOffering->id]['open_session'])->toBeNull()
        ->and($rows[$closedOffering->id]['next_session'])->not->toBeNull();

    $response->assertSee(route('my-classes.show', $openOffering).'#class-sessions', false);
});

it('tidak menandai presensi yang jendelanya sudah lewat', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $student = hubStudent('231000000016', $si);
    $offering = hubOffering($si);
    rptEnroll($offering, $student->student);

    $now = Carbon::now('UTC');
    hubSession($offering, 1, 'open', $now->copy()->subHour(), [
        'attendance_mode' => 'self_checkin',
        'attendance_code' => 'ABC123',
        'attendance_open_at' => $now->copy()->subMinutes(90),
        'attendance_close_at' => $now->copy()->subMinutes(30),
    ]);

    rptWeb($student, '/presensi')->assertOk()->assertDontSee('Presensi dibuka');
});

it('dosen hanya melihat kelas yang diampu beserta pertemuan hari ini dan presensi belum diisi', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $lecturer = hubLecturer('Dosen Hub', $si);
    $assistant = hubLecturer('Asisten Hub', $si);
    $mine = hubOffering($si, ['code' => 'TEACH101']);
    $foreign = hubOffering($si, ['code' => 'ALIEN101']);
    rptTeach($mine, $lecturer->lecturer);
    rptTeach($mine, $assistant->lecturer, 'assistant');
    rptTeach($foreign, hubLecturer('Dosen Lain', $si)->lecturer);
    $student = hubStudent('231000000014', $si);
    rptEnroll($mine, $student->student);

    $today = hubTodayAt(10);
    hubSession($mine, 1, 'completed', $today->copy()->subDays(14)); // lampau tanpa presensi
    $filled = hubSession($mine, 2, 'completed', $today->copy()->subDays(7));
    rptAttend($filled, $student->student, 'present');
    $todaySession = hubSession($mine, 3, 'scheduled', $today);

    $response = rptWeb($lecturer, '/presensi')->assertOk()
        ->assertSee('TEACH101')->assertDontSee('ALIEN101')
        ->assertSee(route('my-classes.sessions.attendance.show', [$mine, $todaySession]), false)
        ->assertSee(route('my-classes.attendance-report.show', $mine), false);

    $row = collect($response->viewData('classes'))->firstWhere('offering_id', $mine->id);
    expect($row['unfilled_sessions'])->toBe(1)
        ->and($row['today_sessions'])->toHaveCount(1)
        // 1 pertemuan diisi hadir dari 2 pertemuan selesai = 50%.
        ->and($row['average_attendance'])->toEqual(50);

    // Asisten hanya melihat: tanpa tautan aksi yang akan berujung 403.
    $assistantView = rptWeb($assistant, '/presensi')->assertOk()->assertSee('TEACH101');
    expect($assistantView->getContent())
        ->not->toContain(route('my-classes.sessions.attendance.show', [$mine, $todaySession]))
        ->not->toContain(route('my-classes.attendance-report.show', $mine));
});

it('menampilkan keadaan kosong yang ramah', function () {
    rptSemester(['is_active' => true]);

    rptWeb(hubStudent('231000000015', rptProgram('SI')), '/presensi')
        ->assertOk()->assertSee('Belum ada kelas aktif');
});

it('menolak peran lain dan tamu tanpa melonggarkan rute dosen yang ada', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $offering = hubOffering($si);
    $student = hubStudent('231000000017', $si);
    rptEnroll($offering, $student->student);

    foreach (['super_admin', 'admin_prodi', 'kaprodi'] as $role) {
        rptWeb(rptUser($role, $si), '/presensi')->assertForbidden();
    }

    // Rute rekap presensi tetap khusus dosen.
    rptWeb($student, route('my-classes.attendance-report.show', $offering))->assertForbidden();

    Auth::forgetGuards();
    $this->get('/presensi')->assertRedirect(route('login'));
});
