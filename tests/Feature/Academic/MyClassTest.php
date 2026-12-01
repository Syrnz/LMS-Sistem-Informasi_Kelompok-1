<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\OfferingSchedule;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function myClassOfferingFixture(string $code, Semester $semester, string $status = 'active'): CourseOffering
{
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => $code,
        'name' => "Kelas Saya {$code}",
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
}

function attachLecturerToClass(User $user, CourseOffering $offering): void
{
    $user->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => 'lecturer',
    ]);
}

function attachStudentToClass(User $user, CourseOffering $offering, string $status = 'active'): Enrollment
{
    $user->assignRole('mahasiswa');

    return Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $user->student->id,
        'status' => $status,
    ]);
}

function addWeeklySchedule(CourseOffering $offering): OfferingSchedule
{
    return OfferingSchedule::create([
        'course_offering_id' => $offering->id,
        'day_of_week' => 1,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'room' => 'Ruang 101',
    ]);
}

it('menampilkan kelas dosen dan mahasiswa beserta detail yang sesuai melalui API', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $offering = myClassOfferingFixture('MC101', $semester);
    addWeeklySchedule($offering);
    $lecturerUser = makeLecturerUser('0712345701');
    attachLecturerToClass($lecturerUser, $offering);
    $studentUser = makeStudentUser('221411100301');
    attachStudentToClass($studentUser, $offering);

    asAcademic($lecturerUser)->getJson('/api/v1/my-classes')->assertOk()->assertJsonPath('data.0.id', $offering->id);
    asAcademic($lecturerUser)->getJson("/api/v1/my-classes/{$offering->id}")
        ->assertOk()
        ->assertJsonPath('data.schedules.0.day_label', 'Senin')
        ->assertJsonPath('data.enrollments.0.student.nim', '221411100301')
        ->assertJsonPath('data.lecturers.0.lecturer.full_name', 'Dosen Uji');

});

it('menampilkan detail kelas milik mahasiswa tanpa daftar peserta melalui API', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $offering = myClassOfferingFixture('MC108', $semester);
    addWeeklySchedule($offering);
    $studentUser = makeStudentUser('221411100306');
    attachStudentToClass($studentUser, $offering);

    asAcademic($studentUser)->getJson('/api/v1/my-classes')->assertOk()->assertJsonPath('data.0.id', $offering->id);
    asAcademic($studentUser)->getJson("/api/v1/my-classes/{$offering->id}")
        ->assertOk()
        ->assertJsonPath('data.schedules.0.room', 'Ruang 101')
        ->assertJsonMissingPath('data.enrollments');
});

it('menampilkan halaman Kelas Saya dan menyesuaikan detail untuk dosen dan mahasiswa', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $offering = myClassOfferingFixture('MC102', $semester);
    addWeeklySchedule($offering);
    $lecturerUser = makeLecturerUser('0712345702');
    attachLecturerToClass($lecturerUser, $offering);
    $studentUser = makeStudentUser('221411100302');
    attachStudentToClass($studentUser, $offering);

    $this->actingAs($lecturerUser)->get('/kelas-saya')->assertOk()->assertSee('Kelas yang Anda ampu');
    $this->actingAs($lecturerUser)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Mahasiswa Terdaftar')
        ->assertSee('221411100302');
    $this->actingAs($studentUser)->get('/kelas-saya')->assertOk()->assertSee('Kelas yang Anda ikuti');
    $this->actingAs($studentUser)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertDontSee('Mahasiswa Terdaftar')
        ->assertSee('Ruang 101');
});

it('mencegah mahasiswa membuka kelas yang bukan miliknya', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $owned = myClassOfferingFixture('MC103', $semester);
    $outside = myClassOfferingFixture('MC104', $semester);
    $studentUser = makeStudentUser('221411100303');
    attachStudentToClass($studentUser, $owned);
    asAcademic($studentUser)->getJson("/api/v1/my-classes/{$outside->id}")->assertForbidden();
    $this->actingAs($studentUser)->get("/kelas-saya/{$outside->id}")->assertForbidden();
});

it('mencegah dosen membuka kelas yang bukan miliknya', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $owned = myClassOfferingFixture('MC109', $semester);
    $outside = myClassOfferingFixture('MC110', $semester);
    $lecturerUser = makeLecturerUser('0712345703');
    attachLecturerToClass($lecturerUser, $owned);

    $this->actingAs($lecturerUser)->get("/kelas-saya/{$outside->id}")->assertForbidden();
    asAcademic($lecturerUser)->getJson("/api/v1/my-classes/{$outside->id}")->assertForbidden();
});

it('menolak mahasiswa membuka kelas draft walaupun terdapat enrollment aktif', function () {
    $year = academicYearFixture(['is_active' => true]);
    $semester = semesterFixture($year, ['is_active' => true]);
    $draft = myClassOfferingFixture('MC105', $semester, 'draft');
    $studentUser = makeStudentUser('221411100304');
    attachStudentToClass($studentUser, $draft);

    asAcademic($studentUser)->getJson("/api/v1/my-classes/{$draft->id}")->assertForbidden();
    $this->actingAs($studentUser)->get("/kelas-saya/{$draft->id}")->assertForbidden();
    asAcademic($studentUser)->getJson('/api/v1/my-classes')->assertJsonMissing(['id' => $draft->id]);
});

it('mendukung filter semester aktif atau semua semester dan pencarian kelas', function () {
    $activeYear = academicYearFixture(['name' => '2025/2026', 'is_active' => true]);
    $activeSemester = semesterFixture($activeYear, ['is_active' => true]);
    $pastYear = academicYearFixture(['name' => '2024/2025', 'start_date' => '2024-08-01', 'end_date' => '2025-07-31']);
    $pastSemester = semesterFixture($pastYear, [
        'code' => 'genap',
        'name' => 'Genap 2024/2025',
        'start_date' => '2025-02-01',
        'end_date' => '2025-07-31',
    ]);
    $activeOffering = myClassOfferingFixture('MC106', $activeSemester);
    $pastOffering = myClassOfferingFixture('MC107', $pastSemester);
    $studentUser = makeStudentUser('221411100305');
    attachStudentToClass($studentUser, $activeOffering);
    attachStudentToClass($studentUser, $pastOffering, 'completed');

    asAcademic($studentUser)->getJson('/api/v1/my-classes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $activeOffering->id);
    asAcademic($studentUser)->getJson('/api/v1/my-classes?semester=all&q=MC107')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $pastOffering->id);
});
