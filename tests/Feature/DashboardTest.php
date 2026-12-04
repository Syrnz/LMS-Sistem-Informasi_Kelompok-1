<?php

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\OfferingLecturer;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\StudyProgram;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @return array{offering: CourseOffering, section: CourseSection}
 */
function dashboardTestOffering(StudyProgram $program, string $status = 'active'): array
{
    static $sequence = 0;
    $sequence++;

    $year = academicYearFixture([
        'name' => '2030-DASH-'.$sequence,
        'start_date' => '2030-01-01',
        'end_date' => '2031-01-01',
    ]);
    $semester = semesterFixture($year, [
        'name' => 'Semester Dashboard '.$sequence,
        'start_date' => '2030-01-01',
        'end_date' => '2030-12-31',
    ]);
    $course = Course::create([
        'study_program_id' => $program->id,
        'code' => 'DB'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Mata Kuliah Dashboard '.$sequence,
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Dashboard '.$sequence,
        'position' => 1,
        'is_published' => true,
    ]);

    return compact('offering', 'section');
}

function dashboardTestEnroll(User $student, CourseOffering $offering, string $status = 'active'): Enrollment
{
    return Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => $status,
    ]);
}

function dashboardTestTeach(User $lecturer, CourseOffering $offering, string $role = 'coordinator'): OfferingLecturer
{
    return OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => $role,
    ]);
}

/** @param array<string, mixed> $overrides */
function dashboardTestAssignment(CourseSection $section, User $creator, array $overrides = []): Assignment
{
    return Assignment::create(array_replace([
        'course_section_id' => $section->id,
        'title' => 'Tugas Dashboard',
        'description' => 'Tugas untuk pengujian dashboard.',
        'max_score' => 100,
        'open_at' => now()->subDay(),
        'due_at' => now()->addDay(),
        'close_at' => now()->addDays(2),
        'allow_late_submission' => true,
        'max_attempts' => 2,
        'submission_type' => 'text',
        'status' => 'published',
        'created_by' => $creator->id,
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function dashboardTestQuiz(CourseSection $section, User $creator, array $overrides = []): Quiz
{
    return Quiz::create(array_replace([
        'course_section_id' => $section->id,
        'title' => 'Kuis Dashboard',
        'description' => 'Kuis untuk pengujian dashboard.',
        'duration_minutes' => 30,
        'open_at' => now()->subHour(),
        'close_at' => now()->addHour(),
        'max_attempts' => 2,
        'shuffle_questions' => false,
        'shuffle_options' => false,
        'result_visibility' => 'after_close',
        'status' => 'published',
        'created_by' => $creator->id,
    ], $overrides));
}

function dashboardTestAttempt(Quiz $quiz, User $student, string $status = 'graded'): QuizAttempt
{
    return QuizAttempt::create([
        'quiz_id' => $quiz->id,
        'student_id' => $student->student->id,
        'attempt_number' => 1,
        'started_at' => now()->subMinutes(5),
        'submitted_at' => now()->subMinute(),
        'score' => 0,
        'status' => $status,
        'question_order' => [],
        'option_orders' => [],
    ]);
}

function dashboardTestAnnouncement(
    User $creator,
    string $title,
    ?CourseOffering $offering = null,
    ?DateTimeInterface $publishedAt = null,
    ?DateTimeInterface $deletedAt = null,
): void {
    DB::table('announcements')->insert([
        'id' => (string) Str::uuid(),
        'category_id' => null,
        'course_offering_id' => $offering?->id,
        'event_id' => null,
        'cover_media_file_id' => null,
        'title' => $title,
        'content' => 'Isi pengumuman dashboard.',
        'scope' => $offering === null ? 'program' : 'course',
        'status' => 'published',
        'is_pinned' => false,
        'published_at' => $publishedAt ?? now()->subDay(),
        'expires_at' => null,
        'created_by' => $creator->id,
        'updated_by' => null,
        'created_at' => now(),
        'updated_at' => now(),
        'deleted_at' => $deletedAt,
    ]);
}

function dashboardTestKaprodi(StudyProgram $program): User
{
    $user = User::factory()->create(['email' => 'kaprodi-dashboard@trunojoyo.ac.id']);
    $user->assignRole('kaprodi');
    DB::table('user_study_programs')->insert([
        'id' => (string) Str::uuid(),
        'user_id' => $user->id,
        'study_program_id' => $program->id,
        'created_at' => now(),
    ]);

    return $user;
}

function dashboardTestAssertCards(TestResponse $response, array $expected): void
{
    $cards = collect($response->viewData('cards'))->mapWithKeys(
        fn (array $card): array => [$card['label'] => $card['value']],
    );

    foreach ($expected as $label => $value) {
        expect($cards->get($label))->toBe($value);
    }
}

it('shows a student their active classes, pending work, available quizzes, attendance, and latest announcements', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $program = studyProgram();
    ['offering' => $offering, 'section' => $section] = dashboardTestOffering($program);
    $student = makeStudentUser('231422100001');
    $student->assignRole('mahasiswa');
    dashboardTestEnroll($student, $offering);

    dashboardTestAssignment($section, $student);
    dashboardTestAssignment($section, $student, [
        'title' => 'Tugas lewat tenggat',
        'due_at' => now()->subSecond(),
    ]);
    $submittedAssignment = dashboardTestAssignment($section, $student, ['title' => 'Tugas terkumpul']);
    AssignmentSubmission::create([
        'assignment_id' => $submittedAssignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
        'submitted_at' => now()->subHour(),
    ]);

    $availableQuiz = dashboardTestQuiz($section, $student);
    dashboardTestAttempt($availableQuiz, $student);
    $exhaustedQuiz = dashboardTestQuiz($section, $student, [
        'title' => 'Kuis habis percobaan',
        'max_attempts' => 1,
    ]);
    dashboardTestAttempt($exhaustedQuiz, $student);
    dashboardTestQuiz($section, $student, [
        'title' => 'Kuis belum dibuka',
        'open_at' => now()->addMinute(),
    ]);
    dashboardTestQuiz($section, $student, [
        'title' => 'Kuis sudah ditutup',
        'close_at' => now(),
    ]);

    foreach ([
        ['status' => 'completed', 'attendance' => 'present'],
        ['status' => 'completed', 'attendance' => 'absent'],
        ['status' => 'scheduled', 'attendance' => 'present'],
    ] as $index => $sessionData) {
        $session = ClassSession::create([
            'course_offering_id' => $offering->id,
            'meeting_number' => $index + 1,
            'title' => 'Pertemuan Dashboard '.($index + 1),
            'start_at' => now()->subDays(3 - $index),
            'end_at' => now()->subDays(3 - $index)->addHour(),
            'status' => $sessionData['status'],
            'attendance_mode' => 'manual',
            'created_by' => $student->id,
        ]);
        Attendance::create([
            'class_session_id' => $session->id,
            'student_id' => $student->student->id,
            'status' => $sessionData['attendance'],
            'recorded_by' => $student->id,
        ]);
    }

    foreach (range(1, 6) as $index) {
        dashboardTestAnnouncement($student, 'Pengumuman '.$index, publishedAt: now()->subDays(6 - $index));
    }
    dashboardTestAnnouncement($student, 'Pengumuman terhapus', deletedAt: now());

    $response = $this->actingAs($student)->get('/dashboard')->assertOk();

    dashboardTestAssertCards($response, [
        'Kelas Aktif' => 1,
        'Tugas Menunggu' => 1,
        'Kuis Aktif' => 1,
        'Kehadiran' => '50%',
    ]);
    $response->assertSee('Halo, '.$student->name)
        ->assertSee('Pengumuman 6')
        ->assertDontSee('Pengumuman 1')
        ->assertDontSee('Pengumuman terhapus')
        ->assertDontSee('Ini halaman contoh');
    expect($response->viewData('announcements'))->toHaveCount(5);
});

it('shows a lecturer their assigned classes, ungraded submissions and essays, active quizzes, and announcements', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $program = studyProgram();
    ['offering' => $offering, 'section' => $section] = dashboardTestOffering($program);
    ['offering' => $otherOffering, 'section' => $otherSection] = dashboardTestOffering($program);
    $lecturer = makeLecturerUser('0798111001');
    $lecturer->assignRole('dosen');
    dashboardTestTeach($lecturer, $offering);
    $student = makeStudentUser('231422100002');
    $student->assignRole('mahasiswa');
    dashboardTestEnroll($student, $offering);

    $assignment = dashboardTestAssignment($section, $lecturer);
    AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
        'submitted_at' => now()->subHour(),
    ]);
    dashboardTestAssignment($otherSection, $lecturer, ['title' => 'Tugas kelas lain']);

    $quiz = dashboardTestQuiz($section, $lecturer);
    $essay = QuizQuestion::create([
        'quiz_id' => $quiz->id,
        'question_text' => 'Jelaskan konsep sistem informasi.',
        'question_type' => 'essay',
        'points' => 10,
        'position' => 1,
    ]);
    $attempt = dashboardTestAttempt($quiz, $student, 'submitted');
    QuizAnswer::create([
        'quiz_attempt_id' => $attempt->id,
        'quiz_question_id' => $essay->id,
        'answer_text' => 'Jawaban belum dinilai.',
    ]);
    dashboardTestAnnouncement($lecturer, 'Pengumuman prodi dosen');
    dashboardTestAnnouncement($lecturer, 'Pengumuman kelas dosen', $offering);
    dashboardTestAnnouncement($lecturer, 'Pengumuman kelas lain', $otherOffering);
    dashboardTestAnnouncement($lecturer, 'Pengumuman lama', publishedAt: now()->subDays(8));

    $response = $this->actingAs($lecturer)->get('/dashboard')->assertOk();

    dashboardTestAssertCards($response, [
        'Kelas Diampu' => 1,
        'Perlu Dinilai' => 2,
        'Kuis Aktif' => 1,
        'Pengumuman Baru' => 2,
    ]);
    $response->assertSee('Pengumuman kelas dosen')
        ->assertDontSee('Pengumuman kelas lain');
});

it('limits an admin prodi dashboard to their program study', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $program = studyProgram();
    $otherProgram = otherProgram();
    ['offering' => $offering, 'section' => $section] = dashboardTestOffering($program);
    ['offering' => $otherOffering, 'section' => $otherSection] = dashboardTestOffering($otherProgram);
    ['section' => $deletedSection] = dashboardTestOffering($program);
    $admin = makeAdminProdi($program, 'admin-dashboard@trunojoyo.ac.id');

    dashboardTestAssignment($section, $admin);
    dashboardTestAssignment($section, $admin, [
        'title' => 'Tugas terlambat yang masih dibuka',
        'due_at' => now()->subHour(),
        'close_at' => now()->addHour(),
    ]);
    dashboardTestAssignment($section, $admin, [
        'title' => 'Tugas terlambat yang sudah ditutup',
        'due_at' => now()->subHour(),
        'close_at' => now()->addHour(),
        'allow_late_submission' => false,
    ]);
    dashboardTestAssignment($section, $admin, [
        'title' => 'Tugas yang sudah ditutup',
        'due_at' => now()->subDays(2),
        'close_at' => now()->subSecond(),
    ]);
    dashboardTestAssignment($otherSection, $admin, ['title' => 'Tugas prodi lain']);
    $deletedSection->delete();
    dashboardTestAssignment($deletedSection, $admin, ['title' => 'Tugas bagian terhapus']);
    dashboardTestQuiz($section, $admin);
    dashboardTestQuiz($otherSection, $admin, ['title' => 'Kuis prodi lain']);
    dashboardTestQuiz($deletedSection, $admin, ['title' => 'Kuis bagian terhapus']);
    dashboardTestAnnouncement($admin, 'Pengumuman umum admin');
    dashboardTestAnnouncement($admin, 'Pengumuman kelas admin', $offering);
    dashboardTestAnnouncement($admin, 'Pengumuman kelas prodi lain', $otherOffering);
    dashboardTestAnnouncement($admin, 'Pengumuman terhapus', $offering, deletedAt: now());
    dashboardTestAnnouncement($admin, 'Pengumuman lama admin', publishedAt: now()->subDays(8));

    $response = $this->actingAs($admin)->get('/dashboard')->assertOk();

    dashboardTestAssertCards($response, [
        'Kelas Aktif' => 2,
        'Tugas Menunggu' => 2,
        'Kuis Aktif' => 1,
        'Pengumuman Baru' => 2,
    ]);
    $response->assertSee('Pengumuman kelas admin')
        ->assertDontSee('Pengumuman kelas prodi lain')
        ->assertDontSee('Pengumuman terhapus');
});

it('shows kaprodi metrics within the managed program', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $program = studyProgram();
    ['section' => $section] = dashboardTestOffering($program);
    $kaprodi = dashboardTestKaprodi($program);
    dashboardTestAssignment($section, $kaprodi);
    dashboardTestQuiz($section, $kaprodi);
    dashboardTestAnnouncement($kaprodi, 'Pengumuman terbaru kaprodi');

    $response = $this->actingAs($kaprodi)->get('/dashboard')->assertOk();

    dashboardTestAssertCards($response, [
        'Kelas Aktif' => 1,
        'Tugas Menunggu' => 1,
        'Kuis Aktif' => 1,
        'Pengumuman Baru' => 1,
    ]);
});

it('shows super admin metrics across all study programs', function () {
    $this->travelTo('2026-12-04 12:00:00');
    $superAdmin = makeSuperAdmin();
    ['offering' => $firstOffering, 'section' => $firstSection] = dashboardTestOffering(studyProgram());
    ['offering' => $secondOffering, 'section' => $secondSection] = dashboardTestOffering(otherProgram());

    dashboardTestAssignment($firstSection, $superAdmin);
    dashboardTestAssignment($secondSection, $superAdmin);
    dashboardTestQuiz($firstSection, $superAdmin);
    dashboardTestQuiz($secondSection, $superAdmin);
    dashboardTestAnnouncement($superAdmin, 'Pengumuman umum super admin');
    dashboardTestAnnouncement($superAdmin, 'Pengumuman kelas prodi SI', $firstOffering);
    dashboardTestAnnouncement($superAdmin, 'Pengumuman kelas prodi TI', $secondOffering);

    $response = $this->actingAs($superAdmin)->get('/dashboard')->assertOk();

    dashboardTestAssertCards($response, [
        'Kelas Aktif' => 2,
        'Tugas Menunggu' => 2,
        'Kuis Aktif' => 2,
        'Pengumuman Baru' => 3,
    ]);
    $response->assertSee('Pengumuman kelas prodi SI')
        ->assertSee('Pengumuman kelas prodi TI');
});
