<?php

use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\SubmissionAttempt;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('supabase');
    $this->withoutVite();
});

function submissionFixture(array $assignmentOverrides = []): array
{
    static $sequence = 0;
    $sequence++;
    $year = academicYearFixture(['name' => '2025/2026 Submission '.$sequence]);
    $semester = semesterFixture($year);
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'SB'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Kelas Pengumpulan '.$sequence,
        'credits' => 3,
    ]);
    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => 'active',
    ]);
    $lecturer = makeLecturerUser('0777'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'coordinator',
    ]);
    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Pengumpulan',
        'position' => 1,
        'is_published' => true,
    ]);
    $assignment = Assignment::create(array_replace([
        'course_section_id' => $section->id,
        'title' => 'Tugas Pengumpulan',
        'description' => 'Kerjakan dan kumpulkan.',
        'max_score' => 100,
        'open_at' => now()->subHour(),
        'due_at' => now()->addHour(),
        'close_at' => now()->addHours(2),
        'allow_late_submission' => true,
        'max_attempts' => 2,
        'submission_type' => 'both',
        'status' => 'published',
        'created_by' => $lecturer->id,
    ], $assignmentOverrides));

    return compact('offering', 'lecturer', 'section', 'assignment');
}

function enrollSubmissionStudent(CourseOffering $offering, string $nim, string $status = 'active'): User
{
    $student = makeStudentUser($nim);
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => $status,
    ]);

    return $student;
}

function submissionPdf(string $name = 'jawaban.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
    );
}

it('menerima jawaban dan mengembalikan attempt yang sama saat kunci idempotensi dipakai ulang', function () {
    ['offering' => $offering, 'assignment' => $assignment] = submissionFixture();
    $student = enrollSubmissionStudent($offering, '251411100601');
    $key = (string) Str::uuid();
    $url = "/api/v1/assignments/{$assignment->id}/submissions";

    $first = asAcademic($student)->withHeader('Idempotency-Key', $key)
        ->postJson($url, ['text' => 'Jawaban pertama'])
        ->assertCreated()
        ->assertJsonPath('data.attempt_number', 1)
        ->assertJsonPath('data.text', 'Jawaban pertama')
        ->assertJsonPath('data.is_late', false);
    $attemptId = $first->json('data.id');

    asAcademic($student)->withHeader('Idempotency-Key', $key)
        ->postJson($url, ['text' => 'Isi berbeda pada retry'])
        ->assertOk()
        ->assertJsonPath('data.id', $attemptId)
        ->assertJsonPath('data.text', 'Jawaban pertama');

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson($url, ['text' => 'Percobaan kedua'])
        ->assertCreated()
        ->assertJsonPath('data.attempt_number', 2);

    asAcademic($student)->getJson("/api/v1/assignments/{$assignment->id}/my-submission")
        ->assertOk()
        ->assertJsonPath('data.attempts_used', 2)
        ->assertJsonPath('data.attempts_remaining', 0)
        ->assertJsonPath('data.can_submit', false)
        ->assertJsonPath('data.submission.status', 'submitted');

    $submissionId = DB::table('assignment_submissions')
        ->where('assignment_id', $assignment->id)
        ->where('student_id', $student->student->id)
        ->value('id');
    expect(SubmissionAttempt::where('assignment_submission_id', $submissionId)->count())
        ->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'submission.submitted')->count())->toBe(2);
});

it('menerima keterlambatan sesuai pengaturan dan menandainya pada attempt', function () {
    $this->travelTo(now()->setTimezone('UTC')->startOfMinute());
    ['offering' => $offering, 'assignment' => $assignment] = submissionFixture([
        'open_at' => now()->subHours(2),
        'due_at' => now()->subMinute(),
        'close_at' => now()->addHour(),
        'allow_late_submission' => true,
        'submission_type' => 'text',
    ]);
    $student = enrollSubmissionStudent($offering, '251411100602');

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson("/api/v1/assignments/{$assignment->id}/submissions", ['text' => 'Jawaban terlambat'])
        ->assertCreated()->assertJsonPath('data.is_late', true);
});

it('menolak pengumpulan sebelum dibuka, setelah batas akhir, atau ketika terlambat tidak diizinkan', function (array $dates) {
    ['offering' => $offering, 'assignment' => $assignment] = submissionFixture([
        ...$dates,
        'submission_type' => 'text',
    ]);
    $student = enrollSubmissionStudent($offering, '251411100603');

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson("/api/v1/assignments/{$assignment->id}/submissions", ['text' => 'Jawaban'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('submission');
})->with([
    'belum dibuka' => fn () => [
        'open_at' => now()->addHour(),
        'due_at' => now()->addHours(2),
        'close_at' => now()->addHours(3),
    ],
    'melewati batas mutlak' => fn () => [
        'open_at' => now()->subHours(3),
        'due_at' => now()->subHours(2),
        'close_at' => now()->subHour(),
        'allow_late_submission' => true,
    ],
    'terlambat tanpa izin' => fn () => [
        'open_at' => now()->subHours(3),
        'due_at' => now()->subHour(),
        'close_at' => now()->addHour(),
        'allow_late_submission' => false,
    ],
]);

it('menolak bentuk jawaban yang tidak sesuai, enrollment tidak aktif, dan attempt melebihi batas', function () {
    ['offering' => $offering, 'assignment' => $assignment] = submissionFixture([
        'submission_type' => 'text',
        'max_attempts' => 1,
    ]);
    $student = enrollSubmissionStudent($offering, '251411100604');
    $url = "/api/v1/assignments/{$assignment->id}/submissions";

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('text');

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson($url, ['text' => 'Percobaan pertama'])
        ->assertCreated();

    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson($url, ['text' => 'Percobaan kedua'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('submission');

    DB::table('enrollments')->where('course_offering_id', $offering->id)
        ->where('student_id', $student->student->id)->update(['status' => 'dropped']);
    asAcademic($student)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson($url, ['text' => 'Enrollment nonaktif'])
        ->assertNotFound();
});

it('membatasi unduhan lampiran submission pada mahasiswa pemilik dan staf berwenang', function () {
    ['offering' => $offering, 'lecturer' => $lecturer, 'assignment' => $assignment] = submissionFixture([
        'submission_type' => 'file',
    ]);
    $student = enrollSubmissionStudent($offering, '251411100605');
    $otherStudent = enrollSubmissionStudent($offering, '251411100606');
    $assistant = makeLecturerUser('0788999901');
    $assistant->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $assistant->lecturer->id,
        'teaching_role' => 'assistant',
    ]);

    $this->actingAs($student)->post(
        "/kelas-saya/{$offering->id}/tugas/{$assignment->id}/kumpulkan",
        ['idempotency_key' => (string) Str::uuid(), 'files' => [submissionPdf()]],
    )->assertRedirect();
    $media = MediaFile::query()->where('purpose', 'submission')->firstOrFail();
    $otherLecturer = makeLecturerUser('0788999902');
    $otherLecturer->assignRole('dosen');
    $inScopeAdmin = makeAdminProdi(studyProgram(), 'submission-admin@trunojoyo.ac.id');
    $outOfScopeAdmin = makeAdminProdi(otherProgram(), 'submission-admin-other@trunojoyo.ac.id');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $this->actingAs($student)->get(route('media.download', $media))->assertRedirect('https://storage.example.test/signed');
    $this->actingAs($otherStudent)->get(route('media.download', $media))->assertForbidden();
    $this->actingAs($lecturer)->get(route('media.download', $media))->assertRedirect('https://storage.example.test/signed');
    $this->actingAs($assistant)->get(route('media.download', $media))->assertForbidden();
    $this->actingAs($otherLecturer)->get(route('media.download', $media))->assertForbidden();
    $this->actingAs($inScopeAdmin)->get(route('media.download', $media))->assertRedirect('https://storage.example.test/signed');
    $this->actingAs($outOfScopeAdmin)->get(route('media.download', $media))->assertForbidden();
});

it('menampilkan detail dan riwayat tugas hanya untuk mahasiswa yang terdaftar', function () {
    ['offering' => $offering, 'assignment' => $assignment] = submissionFixture([
        'submission_type' => 'text',
    ]);
    $student = enrollSubmissionStudent($offering, '251411100607');
    $otherStudent = makeStudentUser('251411100608');
    $otherStudent->assignRole('mahasiswa');

    $this->actingAs($student)->get('/tugas')
        ->assertOk()
        ->assertSee(route('my-classes.assignments.show', [$offering, $assignment]), false);

    $this->actingAs($student)->get(route('my-classes.assignments.show', [$offering, $assignment]))
        ->assertOk()
        ->assertSee('Detail Tugas')
        ->assertSee('Kumpulkan tugas')
        ->assertSee('name="idempotency_key"', false);

    $this->actingAs($otherStudent)->get(route('my-classes.assignments.show', [$offering, $assignment]))
        ->assertNotFound();
});
