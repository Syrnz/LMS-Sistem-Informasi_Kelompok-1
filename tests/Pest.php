<?php

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Lecturer;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

// Semua tes di tests/Feature memakai TestCase Laravel (getJson(), get(), dst.).
pest()->extend(TestCase::class)->in('Feature');

const TEST_PASSWORD = 'Rahasia123';

function studyProgram(): StudyProgram
{
    return StudyProgram::firstOrCreate(
        ['code' => 'SI'],
        ['name' => 'Sistem Informasi', 'degree_level' => 'S1', 'is_active' => true],
    );
}

function makeStudentUser(string $nim = '210411100001', array $user = []): User
{
    $account = User::factory()->create($user + ['email' => "mhs{$nim}@student.kampus.test", 'password' => TEST_PASSWORD]);

    Student::create([
        'user_id' => $account->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => 'Mahasiswa Uji',
        'entry_year' => 2021,
    ]);

    return $account;
}

function makeLecturerUser(string $nidn = '0712345601', array $user = []): User
{
    $account = User::factory()->create($user + ['email' => "dosen{$nidn}@kampus.test", 'password' => TEST_PASSWORD]);

    Lecturer::create([
        'user_id' => $account->id,
        'study_program_id' => studyProgram()->id,
        'nidn' => $nidn,
        'full_name' => 'Dosen Uji',
    ]);

    return $account;
}

/** Header agar request API dianggap berasal dari frontend same-origin (Sanctum stateful). */
function statefulHeaders(): array
{
    return ['Referer' => 'http://localhost:8000/login', 'Origin' => 'http://localhost:8000'];
}

function otherProgram(): StudyProgram
{
    return StudyProgram::firstOrCreate(
        ['code' => 'TI'],
        ['name' => 'Teknik Informatika', 'degree_level' => 'S1', 'is_active' => true],
    );
}

function makeSuperAdmin(): User
{
    $user = User::where('email', 'super@trunojoyo.ac.id')->first()
        ?? User::factory()->create([
            'name' => 'Super Admin Uji',
            'email' => 'super@trunojoyo.ac.id',
            'password' => TEST_PASSWORD,
        ]);

    $user->assignRole('super_admin');

    return $user;
}

/** Admin Prodi dengan scope ke prodi yang diberikan. */
function makeAdminProdi(StudyProgram $program, string $email = 'adminprodi@trunojoyo.ac.id'): User
{
    $user = User::where('email', $email)->first()
        ?? User::factory()->create([
            'name' => 'Admin Prodi Uji',
            'email' => $email,
            'password' => TEST_PASSWORD,
        ]);

    $user->assignRole('admin_prodi');

    DB::table('user_study_programs')->updateOrInsert(
        ['user_id' => $user->id, 'study_program_id' => $program->id],
        ['id' => (string) Str::uuid(), 'created_at' => now()]
    );

    return $user;
}

/** Payload valid untuk membuat mahasiswa. */
function studentPayload(array $override = []): array
{
    return $override + [
        'name' => 'Mahasiswa Baru',
        'email' => 'baru@student.trunojoyo.ac.id',
        'roles' => ['mahasiswa'],
        'profile_type' => 'student',
        'study_program_id' => studyProgram()->id,
        'nim' => '220411100001',
        'entry_year' => 2022,
    ];
}

// ---------------------------------------------------------------- Fase 3A: data akademik

/** Tahun akademik 2025/2026 (nonaktif) kecuali di-override. */
function academicYearFixture(array $override = []): AcademicYear
{
    return AcademicYear::create($override + [
        'name' => '2025/2026',
        'start_date' => '2025-08-01',
        'end_date' => '2026-07-31',
        'is_active' => false,
    ]);
}

/** Semester ganjil dalam $year (nonaktif) kecuali di-override. */
function semesterFixture(AcademicYear $year, array $override = []): Semester
{
    return Semester::create($override + [
        'academic_year_id' => $year->id,
        'code' => 'ganjil',
        'name' => 'Ganjil '.$year->name,
        'start_date' => '2025-08-01',
        'end_date' => '2026-01-31',
        'is_active' => false,
    ]);
}

/** Satu kelas perkuliahan (beserta mata kuliahnya) pada $semester; mengembalikan id kelas. */
function offeringFixture(Semester $semester): string
{
    $courseId = (string) Str::uuid();
    $offeringId = (string) Str::uuid();

    DB::table('courses')->insert([
        'id' => $courseId,
        'study_program_id' => studyProgram()->id,
        'code' => 'SI101',
        'name' => 'Pengantar Sistem Informasi',
        'credits' => 3,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('course_offerings')->insert([
        'id' => $offeringId,
        'course_id' => $courseId,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 40,
        'delivery_mode' => 'offline',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $offeringId;
}

function classSessionOfferingFixture(string $status = 'active', ?StudyProgram $program = null): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $program ??= studyProgram();
    $semester = semesterFixture(academicYearFixture(['name' => '2025/2026 Sesi '.$sequence]));
    $course = Course::create([
        'study_program_id' => $program->id,
        'code' => 'CS'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kelas Pertemuan '.$sequence,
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

/** Request API sebagai $user (cookie session + header same-origin Sanctum). */
function asAcademic(User $user)
{
    return test()->flushSession()->actingAs($user, 'web')->withHeaders(statefulHeaders());
}
