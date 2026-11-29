<?php

use App\Models\Lecturer;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\User;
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
