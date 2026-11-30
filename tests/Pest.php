<?php

use App\Models\Lecturer;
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
    $user = User::factory()->create(['name' => 'Super Admin Uji', 'email' => 'super@trunojoyo.ac.id', 'password' => TEST_PASSWORD]);
    $user->assignRole('super_admin');

    return $user;
}

/** Admin Prodi dengan scope ke prodi yang diberikan. */
function makeAdminProdi(StudyProgram $program, string $email = 'adminprodi@trunojoyo.ac.id'): User
{
    $user = User::factory()->create(['name' => 'Admin Prodi Uji', 'email' => $email, 'password' => TEST_PASSWORD]);
    $user->assignRole('admin_prodi');

    DB::table('user_study_programs')->insert([
        'id' => (string) Str::uuid(),
        'user_id' => $user->id,
        'study_program_id' => $program->id,
        'created_at' => now(),
    ]);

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
