<?php

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\FinalGrade;
use App\Models\Lecturer;
use App\Models\OfferingLecturer;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Helper bersama tes laporan akademik. Semua nama berprefiks "rpt" agar tidak bentrok
 * dengan helper global di berkas tes lain.
 */
function rptSemester(array $override = []): Semester
{
    static $sequence = 0;
    $sequence++;

    $year = AcademicYear::create([
        'name' => 'RPT'.$sequence,
        'start_date' => '2025-08-01',
        'end_date' => '2099-12-31',
        'is_active' => false,
    ]);

    return Semester::create($override + [
        'academic_year_id' => $year->id,
        'code' => 'ganjil',
        'name' => 'Semester RPT '.$sequence,
        'start_date' => '2026-08-01',
        'end_date' => '2099-12-31',
        'is_active' => false,
    ]);
}

function rptProgram(string $code = 'SI'): StudyProgram
{
    return StudyProgram::firstOrCreate(
        ['code' => $code],
        ['name' => 'Prodi '.$code, 'degree_level' => 'S1', 'is_active' => true],
    );
}

/** Pengguna dengan satu peran; $program mengisi cakupan prodi (user_study_programs). */
function rptUser(string $role, ?StudyProgram $program = null): User
{
    static $sequence = 0;
    $sequence++;

    $user = User::factory()->create(['email' => "rpt{$sequence}@trunojoyo.ac.id"]);

    if ($role !== '') {
        $user->assignRole($role);
    }

    if ($program !== null) {
        DB::table('user_study_programs')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'study_program_id' => $program->id,
            'created_at' => now(),
        ]);
    }

    return $user;
}

function rptOffering(Semester $semester, StudyProgram $program, array $override = []): CourseOffering
{
    static $sequence = 0;
    $sequence++;

    $course = Course::create([
        'study_program_id' => $program->id,
        'code' => $override['code'] ?? 'RP'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => $override['name'] ?? 'Mata Kuliah Rpt '.$sequence,
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => $override['class_code'] ?? 'A',
        'capacity' => 40,
        'delivery_mode' => 'offline',
        'status' => $override['status'] ?? 'active',
    ]);
}

function rptLecturer(string $name, StudyProgram $program): Lecturer
{
    static $sequence = 0;
    $sequence++;

    $user = User::factory()->create(['name' => $name, 'email' => "rptdosen{$sequence}@trunojoyo.ac.id"]);

    return Lecturer::create([
        'user_id' => $user->id,
        'study_program_id' => $program->id,
        'nidn' => '07'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT),
        'full_name' => $name,
    ]);
}

function rptTeach(CourseOffering $offering, Lecturer $lecturer, string $role = 'coordinator'): void
{
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->id,
        'teaching_role' => $role,
    ]);
}

function rptStudent(string $nim, StudyProgram $program, string $name = 'Mahasiswa Rpt'): Student
{
    static $sequence = 0;
    $sequence++;

    $user = User::factory()->create(['email' => "rptmhs{$sequence}@student.trunojoyo.ac.id"]);

    return Student::create([
        'user_id' => $user->id,
        'study_program_id' => $program->id,
        'nim' => $nim,
        'full_name' => $name,
        'entry_year' => 2022,
    ]);
}

function rptEnroll(CourseOffering $offering, Student $student, string $status = 'active'): void
{
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'status' => $status,
    ]);
}

function rptSession(CourseOffering $offering, int $number, string $status): ClassSession
{
    $creator = User::factory()->create();
    $day = str_pad((string) min($number, 28), 2, '0', STR_PAD_LEFT);

    return ClassSession::create([
        'course_offering_id' => $offering->id,
        'meeting_number' => $number,
        'title' => "Pertemuan {$number}",
        'start_at' => "2026-09-{$day} 09:00:00",
        'end_at' => "2026-09-{$day} 10:00:00",
        'attendance_mode' => 'manual',
        'status' => $status,
        'created_by' => $creator->id,
    ]);
}

function rptAttend(ClassSession $session, Student $student, string $status): void
{
    Attendance::create([
        'class_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => $status,
    ]);
}

function rptSection(CourseOffering $offering): string
{
    $id = (string) Str::uuid();

    DB::table('course_sections')->insert([
        'id' => $id,
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Rpt',
        'position' => 0,
        'is_published' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function rptAssignment(string $sectionId, string $title = 'Tugas Rpt'): string
{
    $id = (string) Str::uuid();

    DB::table('assignments')->insert([
        'id' => $id,
        'course_section_id' => $sectionId,
        'title' => $title,
        'max_score' => 100,
        'status' => 'published',
        'created_by' => User::factory()->create()->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

function rptSubmission(string $assignmentId, Student $student, string $status, ?float $score = null): void
{
    DB::table('assignment_submissions')->insert([
        'id' => (string) Str::uuid(),
        'assignment_id' => $assignmentId,
        'student_id' => $student->id,
        'status' => $status,
        'score' => $score,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** @return array{quiz: string, question: string} */
function rptEssayQuiz(string $sectionId): array
{
    $quizId = (string) Str::uuid();
    $questionId = (string) Str::uuid();

    DB::table('quizzes')->insert([
        'id' => $quizId,
        'course_section_id' => $sectionId,
        'title' => 'Kuis Rpt',
        'duration_minutes' => 30,
        'status' => 'published',
        'created_by' => User::factory()->create()->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('quiz_questions')->insert([
        'id' => $questionId,
        'quiz_id' => $quizId,
        'question_text' => 'Jelaskan konsep normalisasi.',
        'question_type' => 'essay',
        'points' => 10,
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return ['quiz' => $quizId, 'question' => $questionId];
}

/** @param array{quiz: string, question: string} $quiz */
function rptEssayAnswer(array $quiz, Student $student, string $attemptStatus, bool $isGraded): void
{
    $attemptId = (string) Str::uuid();

    DB::table('quiz_attempts')->insert([
        'id' => $attemptId,
        'quiz_id' => $quiz['quiz'],
        'student_id' => $student->id,
        'attempt_number' => 1,
        'status' => $attemptStatus,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('quiz_answers')->insert([
        'id' => (string) Str::uuid(),
        'quiz_attempt_id' => $attemptId,
        'quiz_question_id' => $quiz['question'],
        'answer_text' => 'Jawaban uji.',
        'graded_at' => $isGraded ? now() : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function rptFinalGrade(CourseOffering $offering, Student $student, float $score, string $letter, string $status = 'published'): void
{
    FinalGrade::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->id,
        'final_score' => $score,
        'letter_grade' => $letter,
        'status' => $status,
        'published_at' => $status === 'published' ? now() : null,
    ]);
}

/** Permintaan API sebagai $user (cookie session + header same-origin Sanctum). */
function rptApi(User $user, string $uri)
{
    Auth::forgetGuards();

    return asAcademic($user)->getJson($uri);
}

function rptWeb(User $user, string $uri)
{
    Auth::forgetGuards();

    return test()->flushSession()->actingAs($user, 'web')->get($uri);
}

/** @return array<int, string> */
function rptWebPaths(): array
{
    return ['/laporan', '/laporan/kelas', '/laporan/mahasiswa-berisiko', '/laporan/beban-dosen'];
}

/** @return array<int, string> */
function rptApiPaths(): array
{
    return [
        '/api/v1/reports/summary',
        '/api/v1/reports/offerings',
        '/api/v1/reports/at-risk-students',
        '/api/v1/reports/lecturer-workload',
    ];
}

/** @return array<int, string> */
function rptExportTypes(): array
{
    return ['summary', 'offerings', 'at-risk-students', 'lecturer-workload'];
}

function rptWithQuery(string $path, array $query): string
{
    return $path.($query === [] ? '' : '?'.http_build_query($query));
}

function rptQueryCount(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * Data kecil dengan angka yang dihitung manual (lihat komentar di tes yang memakainya).
 *
 * @return array<string, mixed>
 */
function rptAccuracyData(): array
{
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);

    $o1 = rptOffering($semester, $si, ['code' => 'RPT101', 'name' => 'Algoritma']);
    $o2 = rptOffering($semester, $si, ['code' => 'RPT102', 'name' => 'Basis Data']);
    $o3 = rptOffering($semester, $si, ['code' => 'RPT103', 'name' => 'Jaringan', 'status' => 'completed']);

    [$a, $b, $c, $d, $e] = [
        rptStudent('231000000001', $si, 'Andi A'),
        rptStudent('231000000002', $si, 'Budi B'),
        rptStudent('231000000003', $si, 'Cici C'),
        rptStudent('231000000004', $si, 'Dedi D'),
        rptStudent('231000000005', $si, 'Eka E'),
    ];

    foreach ([$a, $b, $c] as $student) {
        rptEnroll($o1, $student);
    }
    rptEnroll($o1, $d, 'dropped');
    rptEnroll($o2, $a);
    rptEnroll($o3, $e, 'completed');

    $l1 = rptLecturer('Dosen Koordinator', $si);
    $l2 = rptLecturer('Dosen Pengampu', $si);
    $l3 = rptLecturer('Dosen Asisten', $si);
    rptTeach($o1, $l1, 'coordinator');
    rptTeach($o1, $l2, 'lecturer');
    rptTeach($o2, $l2, 'coordinator');
    rptTeach($o2, $l3, 'assistant');
    rptTeach($o3, $l1, 'coordinator');

    $sessions = [];
    foreach ([1, 2, 3, 4] as $number) {
        $sessions[$number] = rptSession($o1, $number, 'completed');
    }
    $scheduled = rptSession($o1, 5, 'scheduled');
    rptSession($o1, 6, 'cancelled');

    foreach ([
        [1, $a, 'present'], [2, $a, 'present'], [3, $a, 'late'], [4, $a, 'absent'],
        [1, $b, 'present'], [2, $b, 'excused'], [3, $b, 'absent'],
        [1, $d, 'present'], [2, $d, 'present'], [3, $d, 'present'], [4, $d, 'present'],
    ] as [$number, $student, $status]) {
        rptAttend($sessions[$number], $student, $status);
    }
    rptAttend($scheduled, $a, 'present');

    $section = rptSection($o1);
    $assignmentOne = rptAssignment($section, 'Tugas 1');
    $assignmentTwo = rptAssignment($section, 'Tugas 2');
    rptSubmission($assignmentOne, $a, 'graded', 80);
    rptSubmission($assignmentOne, $b, 'submitted');
    rptSubmission($assignmentOne, $c, 'submitted');
    rptSubmission($assignmentOne, $d, 'submitted');
    rptSubmission($assignmentTwo, $a, 'graded', 60);
    rptSubmission($assignmentTwo, $b, 'graded', 90);
    rptSubmission($assignmentTwo, $d, 'graded', 100);

    $quiz = rptEssayQuiz($section);
    rptEssayAnswer($quiz, $a, 'submitted', false);
    rptEssayAnswer($quiz, $b, 'submitted', true);
    rptEssayAnswer($quiz, $c, 'in_progress', false);
    rptEssayAnswer($quiz, $d, 'submitted', false);

    rptFinalGrade($o1, $a, 90, 'A');
    rptFinalGrade($o1, $b, 70, 'B');
    rptFinalGrade($o1, $c, 20, 'E', 'draft');
    rptFinalGrade($o3, $e, 100, 'A');

    return compact('si', 'semester', 'o1', 'o2', 'o3', 'a', 'b', 'c', 'd', 'e', 'l1', 'l2', 'l3');
}
