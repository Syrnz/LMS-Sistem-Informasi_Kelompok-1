<?php

use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Learning\QuizAttemptService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
    Storage::fake('supabase');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');
});

/**
 * Kelas + kuis + satu attempt MC yang sudah melewati deadline (masih in_progress).
 *
 * @return array{offering: CourseOffering, quiz: Quiz, student: User, attempt: QuizAttempt}
 */
function opsExpiredAttemptFixture(): array
{
    static $sequence = 0;
    $sequence++;

    $program = StudyProgram::firstOrCreate(['code' => 'SI'], ['name' => 'Sistem Informasi', 'degree_level' => 'S1']);
    $year = AcademicYear::create(['name' => 'OPS'.$sequence, 'start_date' => '2026-08-01', 'end_date' => '2099-12-31']);
    $semester = Semester::create([
        'academic_year_id' => $year->id, 'code' => 'ganjil', 'name' => 'Ganjil Ops '.$sequence,
        'start_date' => '2026-08-01', 'end_date' => '2099-12-31', 'is_active' => true,
    ]);
    $course = Course::create(['study_program_id' => $program->id, 'code' => 'OPS'.$sequence, 'name' => 'Kuis Ops', 'credits' => 3]);
    $offering = CourseOffering::create([
        'course_id' => $course->id, 'semester_id' => $semester->id, 'class_code' => 'A',
        'capacity' => 40, 'delivery_mode' => 'offline', 'status' => 'active',
    ]);

    $creator = User::factory()->create();
    $section = CourseSection::create([
        'course_offering_id' => $offering->id, 'title' => 'Bagian', 'position' => 0, 'is_published' => true,
    ]);
    $quiz = Quiz::create([
        'course_section_id' => $section->id, 'title' => 'Kuis Kedaluwarsa', 'duration_minutes' => 30,
        'max_attempts' => 1, 'status' => 'published', 'created_by' => $creator->id,
    ]);
    $question = QuizQuestion::create([
        'quiz_id' => $quiz->id, 'question_text' => 'Pilih benar', 'question_type' => 'multiple_choice',
        'points' => 2, 'position' => 1,
    ]);
    $correct = QuizOption::create(['quiz_question_id' => $question->id, 'option_text' => 'Benar', 'is_correct' => true, 'position' => 0]);

    $studentUser = User::factory()->create(['email' => "ops{$sequence}@student.kampus.test"]);
    $studentUser->assignRole('mahasiswa');
    $student = Student::create([
        'user_id' => $studentUser->id, 'study_program_id' => $program->id,
        'nim' => '31'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT), 'full_name' => 'Mahasiswa Ops', 'entry_year' => 2022,
    ]);
    Enrollment::create(['course_offering_id' => $offering->id, 'student_id' => $student->id, 'status' => 'active']);

    $attempt = QuizAttempt::create([
        'quiz_id' => $quiz->id, 'student_id' => $student->id, 'attempt_number' => 1,
        'started_at' => now()->subHours(2), 'status' => 'in_progress',
    ]);
    QuizAnswer::create([
        'quiz_attempt_id' => $attempt->id, 'quiz_question_id' => $question->id,
        'quiz_option_id' => $correct->id, 'is_correct' => null, 'score' => null,
    ]);

    return ['offering' => $offering, 'quiz' => $quiz, 'student' => $studentUser, 'attempt' => $attempt];
}

function opsOldNotification(User $target): void
{
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\OpsNotification',
        'notifiable_type' => User::class,
        'notifiable_id' => $target->id,
        'data' => json_encode(['title' => 'Lama']),
        'read_at' => now()->subDays(200),
        'created_at' => now()->subDays(200),
        'updated_at' => now()->subDays(200),
    ]);
}

it('mengembalikan 404 bila CRON_SECRET tidak diset', function () {
    config(['security.cron.secret' => null]);

    $this->get('/internal/cron/housekeeping')->assertNotFound();
});

it('menolak token salah dengan 401 tanpa detail', function () {
    config(['security.cron.secret' => 'rahasia-uji']);

    $response = $this->get('/internal/cron/housekeeping', ['Authorization' => 'Bearer salah'])
        ->assertUnauthorized()
        ->assertJsonStructure(['message']);

    expect($response->getContent())->not->toContain('rahasia-uji')
        ->not->toContain('stack');
});

it('menjalankan housekeeping idempoten dan mengembalikan ringkasan jumlah', function () {
    config(['security.cron.secret' => 'rahasia-uji']);
    $data = opsExpiredAttemptFixture();
    opsOldNotification($data['student']);

    $first = $this->withHeader('Authorization', 'Bearer rahasia-uji')
        ->get('/internal/cron/housekeeping')->assertOk();

    expect($first->json('summary.quiz_attempts_finalized'))->toBe(1)
        ->and($first->json('summary.notifications_deleted'))->toBe(1)
        ->and($first->json('data'))->toBeNull();

    $data['attempt']->refresh();
    expect($data['attempt']->status)->toBe('expired')
        ->and((float) $data['attempt']->score)->toBe(2.0);
    expect(DB::table('notifications')->count())->toBe(0);

    // Panggilan kedua tidak menghasilkan efek ganda.
    $second = $this->withHeader('Authorization', 'Bearer rahasia-uji')
        ->get('/internal/cron/housekeeping')->assertOk();

    expect($second->json('summary.quiz_attempts_finalized'))->toBe(0)
        ->and($second->json('summary.notifications_deleted'))->toBe(0);
});

it('membatasi endpoint cron dengan throttle', function () {
    config(['security.cron.secret' => 'rahasia-uji']);

    for ($i = 0; $i < 6; $i++) {
        $this->withHeader('Authorization', 'Bearer rahasia-uji')->get('/internal/cron/housekeeping')->assertOk();
    }

    $this->withHeader('Authorization', 'Bearer rahasia-uji')->get('/internal/cron/housekeeping')->assertStatus(429);
});

it('finalisasi saat rekap kuis dosen diakses tanpa penjadwal', function () {
    $data = opsExpiredAttemptFixture();
    $admin = makeSuperAdmin();

    $this->actingAs($admin)->get(route('my-classes.quizzes-report.show', $data['offering']))->assertOk();

    expect($data['attempt']->refresh()->status)->toBe('expired');
});

it('finalisasi saat buku nilai diakses tanpa penjadwal', function () {
    $data = opsExpiredAttemptFixture();
    $admin = makeSuperAdmin();

    $this->actingAs($admin)->get(route('my-classes.gradebook.show', $data['offering']))->assertOk();

    expect($data['attempt']->refresh()->status)->toBe('expired')
        ->and((float) $data['attempt']->score)->toBe(2.0);
});

it('finalisasi saat mahasiswa membuka info kuis', function () {
    $data = opsExpiredAttemptFixture();

    app(QuizAttemptService::class)->infoForStudent($data['quiz'], $data['student']);

    expect($data['attempt']->refresh()->status)->toBe('expired');
});

it('menolak perubahan audit_logs dan memastikan RLS aktif (PostgreSQL)', function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Hanya berjalan di PostgreSQL.');
    }

    $userId = (string) Str::uuid();
    $id = (string) Str::uuid();
    DB::table('audit_logs')->insert([
        'id' => $id, 'user_id' => null, 'action' => 'ops.test', 'module' => 'ops',
        'entity_type' => null, 'entity_id' => null, 'old_values' => null, 'new_values' => null,
        'ip_address' => null, 'user_agent' => null, 'created_at' => now(),
    ]);

    expect(fn () => DB::table('audit_logs')->where('id', $id)->update(['action' => 'ops.ubah']))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('audit_logs')->where('id', $id)->delete())
        ->toThrow(QueryException::class);

    $tablesWithoutRls = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND rowsecurity = false");
    expect($tablesWithoutRls)->toBe([]);
});
