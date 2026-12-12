<?php

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Models\Enrollment;
use App\Models\Lecturer;
use App\Models\OfferingLecturer;
use App\Models\Student;
use App\Models\SubmissionAttempt;
use App\Models\User;
use App\Notifications\AssignmentGraded;
use App\Notifications\FinalGradePublished;
use App\Notifications\NewDiscussionReply;
use App\Notifications\NewDiscussionThread;
use App\Services\Learning\FinalGradeService;
use App\Services\Learning\SubmissionGradingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function ntfOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2026/2027 Notifikasi '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'NTF'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Pemrograman Web',
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 40,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
}

function ntfStudent(CourseOffering $offering, string $status = 'active'): User
{
    static $sequence = 0;
    $sequence++;
    $nim = '5104'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    $user = User::factory()->create([
        'email' => "ntf{$nim}@student.kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('mahasiswa');
    Student::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => 'Mahasiswa Notifikasi '.$sequence,
        'entry_year' => 2021,
    ]);
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $user->student->id,
        'enrolled_at' => now(),
        'status' => $status,
    ]);

    return $user;
}

function ntfLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $user = User::factory()->create([
        'email' => "ntflect{$sequence}@kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('dosen');
    $lecturer = Lecturer::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nidn' => '0762'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
        'full_name' => 'Dosen Notifikasi '.$sequence,
    ]);
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function ntfThread(CourseOffering $offering, User $author): DiscussionThread
{
    return DiscussionThread::create([
        'course_offering_id' => $offering->id,
        'user_id' => $author->id,
        'title' => 'Topik Notifikasi',
        'content' => 'Isi topik notifikasi.',
        'status' => 'open',
    ]);
}

function ntfReply(DiscussionThread $thread, User $author, ?DiscussionReply $parent = null): DiscussionReply
{
    return DiscussionReply::create([
        'discussion_thread_id' => $thread->id,
        'user_id' => $author->id,
        'parent_reply_id' => $parent?->id,
        'content' => 'Isi balasan notifikasi.',
    ]);
}

function ntfNotification(User $user, array $overrides = []): string
{
    $id = (string) Str::uuid();
    $data = array_replace([
        'title' => 'Notifikasi Uji',
        'message' => 'Pesan notifikasi uji.',
        'url' => '/notifikasi',
        'kind' => 'discussion.thread_created',
        'course_offering_id' => null,
    ], $overrides['data'] ?? []);

    DB::table('notifications')->insert([
        'id' => $id,
        'type' => NewDiscussionThread::class,
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => json_encode($data),
        'read_at' => $overrides['read_at'] ?? null,
        'created_at' => $overrides['created_at'] ?? now(),
        'updated_at' => $overrides['updated_at'] ?? now(),
    ]);

    return $id;
}

it('mengirim notifikasi topik baru hanya ke dosen pengampu selain penulis', function () {
    $offering = ntfOffering();
    $coordinator = ntfLecturer($offering, 'coordinator');
    $lecturer = ntfLecturer($offering, 'lecturer');
    $assistant = ntfLecturer($offering, 'assistant');
    $author = ntfStudent($offering);
    $otherStudent = ntfStudent($offering);

    Notification::fake();

    Auth::forgetGuards();
    asAcademic($author)->postJson("/api/v1/course-offerings/{$offering->id}/discussions", [
        'title' => 'Topik Baru Notifikasi',
        'content' => 'Isi topik baru.',
    ])->assertCreated();

    foreach ([$coordinator, $lecturer, $assistant] as $recipient) {
        Notification::assertSentTo($recipient, NewDiscussionThread::class);
    }

    Notification::assertNotSentTo($author, NewDiscussionThread::class);
    Notification::assertNotSentTo($otherStudent, NewDiscussionThread::class);
});

it('mengirim notifikasi balasan baru ke penulis topik dan penulis induk tanpa pelaku atau duplikat', function () {
    $offering = ntfOffering();
    $threadAuthor = ntfStudent($offering);
    $parentAuthor = ntfStudent($offering);
    $replier = ntfStudent($offering);
    $thread = ntfThread($offering, $threadAuthor);
    $parent = ntfReply($thread, $parentAuthor);

    Notification::fake();

    Auth::forgetGuards();
    asAcademic($replier)->postJson("/api/v1/discussions/{$thread->id}/replies", [
        'content' => 'Balasan kepada balasan.',
        'parent_reply_id' => $parent->id,
    ])->assertCreated();

    Notification::assertSentTo($threadAuthor, NewDiscussionReply::class);
    Notification::assertSentTo($parentAuthor, NewDiscussionReply::class);
    Notification::assertNotSentTo($replier, NewDiscussionReply::class);

    Notification::fake();
    $sameAuthorThread = ntfThread($offering, $threadAuthor);
    $sameAuthorParent = ntfReply($sameAuthorThread, $threadAuthor);

    Auth::forgetGuards();
    asAcademic($replier)->postJson("/api/v1/discussions/{$sameAuthorThread->id}/replies", [
        'content' => 'Balasan tanpa duplikat.',
        'parent_reply_id' => $sameAuthorParent->id,
    ])->assertCreated();

    Notification::assertSentToTimes($threadAuthor, NewDiscussionReply::class, 1);
});

it('tidak mengirim notifikasi diskusi kepada mahasiswa yang sudah dropped', function () {
    $offering = ntfOffering();
    $threadAuthor = ntfStudent($offering);
    $replier = ntfStudent($offering);
    $thread = ntfThread($offering, $threadAuthor);

    $threadAuthor->student->enrollments()
        ->where('course_offering_id', $offering->id)
        ->update(['status' => 'dropped']);

    Notification::fake();

    Auth::forgetGuards();
    asAcademic($replier)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Balasan.'])
        ->assertCreated();

    Notification::assertNotSentTo($threadAuthor, NewDiscussionReply::class);
});

it('mengirim notifikasi nilai akhir hanya kepada mahasiswa penerima tanpa angka nilai', function () {
    $offering = ntfOffering();
    $coordinator = ntfLecturer($offering, 'coordinator');
    $active = ntfStudent($offering, 'active');
    $completed = ntfStudent($offering, 'completed');
    $dropped = ntfStudent($offering, 'dropped');

    $item = AssessmentItem::create([
        'course_offering_id' => $offering->id,
        'name' => 'UTS',
        'category' => 'midterm',
        'weight' => 100,
        'max_score' => 100,
    ]);

    foreach ([$active, $completed, $dropped] as $student) {
        AssessmentScore::create([
            'assessment_item_id' => $item->id,
            'student_id' => $student->student->id,
            'score' => 80,
        ]);
    }

    Notification::fake();

    app(FinalGradeService::class)->publish($offering, false, $coordinator);

    Notification::assertSentTo($active, FinalGradePublished::class);
    Notification::assertSentTo($completed, FinalGradePublished::class);
    Notification::assertNotSentTo($dropped, FinalGradePublished::class);
    Notification::assertNotSentTo($coordinator, FinalGradePublished::class);

    $sent = Notification::sent($active, FinalGradePublished::class)->first();
    $data = $sent->toArray($active);

    expect($data['message'])->toContain('Nilai akhir Pemrograman Web sudah dipublikasikan.')
        ->and($data['message'])->not->toContain('80')
        ->and($data['url'])->toStartWith('/')
        ->and($data['url'])->not->toStartWith('//')
        ->and($data['kind'])->toBe('final_grade.published')
        ->and($data['course_offering_id'])->toBe($offering->id);
});

it('mengirim notifikasi tugas dinilai hanya kepada pemilik pengumpulan tanpa angka nilai', function () {
    $offering = ntfOffering();
    $lecturer = ntfLecturer($offering, 'coordinator');
    $student = ntfStudent($offering);

    $section = CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => 'Bagian Notifikasi',
        'position' => 1,
        'is_published' => true,
    ]);
    $assignment = Assignment::create([
        'course_section_id' => $section->id,
        'title' => 'Tugas Notifikasi',
        'max_score' => 100,
        'status' => 'published',
        'created_by' => $lecturer->id,
    ]);
    $submission = AssignmentSubmission::create([
        'assignment_id' => $assignment->id,
        'student_id' => $student->student->id,
        'status' => 'submitted',
        'submitted_at' => now(),
    ]);
    SubmissionAttempt::create([
        'assignment_submission_id' => $submission->id,
        'attempt_number' => 1,
        'submission_text' => 'Jawaban.',
        'submitted_at' => now(),
        'is_late' => false,
    ]);

    Notification::fake();

    app(SubmissionGradingService::class)->grade($submission, 85, 'Baik.', $lecturer);

    Notification::assertSentTo($student, AssignmentGraded::class);
    Notification::assertNotSentTo($lecturer, AssignmentGraded::class);

    $sent = Notification::sent($student, AssignmentGraded::class)->first();
    $data = $sent->toArray($student);

    expect($data['message'])->not->toContain('85')
        ->and($data['url'])->toStartWith('/')
        ->and($data['kind'])->toBe('assignment.graded');
});

it('tidak menggagalkan aksi utama saat pengiriman notifikasi melempar exception', function () {
    $offering = ntfOffering();
    $coordinator = ntfLecturer($offering, 'coordinator');
    $student = ntfStudent($offering);

    $item = AssessmentItem::create([
        'course_offering_id' => $offering->id,
        'name' => 'UTS',
        'category' => 'midterm',
        'weight' => 100,
        'max_score' => 100,
    ]);
    AssessmentScore::create([
        'assessment_item_id' => $item->id,
        'student_id' => $student->student->id,
        'score' => 90,
    ]);

    Notification::shouldReceive('send')->andThrow(new RuntimeException('Notifikasi gagal.'));

    $result = app(FinalGradeService::class)->publish($offering, false, $coordinator);

    expect($result['status'])->toBe('published')
        ->and(DB::table('final_grades')->where('course_offering_id', $offering->id)->count())->toBe(1);
});

it('membuka notifikasi hanya milik sendiri dan menandainya dibaca', function () {
    $owner = ntfStudent(ntfOffering());
    $other = ntfStudent(ntfOffering());
    $ownId = ntfNotification($owner, ['data' => ['url' => '/notifikasi']]);
    $otherId = ntfNotification($other);

    Auth::forgetGuards();
    $this->actingAs($owner)->post("/notifikasi/{$otherId}/buka")->assertNotFound();

    Auth::forgetGuards();
    $this->actingAs($owner)->post("/notifikasi/{$ownId}/buka")->assertRedirect('/notifikasi');

    expect(DB::table('notifications')->where('id', $ownId)->value('read_at'))->not->toBeNull();
});

it('menandai semua dibaca dan menghitung unread count melalui api', function () {
    $user = ntfStudent(ntfOffering());
    ntfNotification($user);
    ntfNotification($user);
    $readId = ntfNotification($user, ['read_at' => now()]);

    Auth::forgetGuards();
    asAcademic($user)->getJson('/api/v1/me/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 2);

    Auth::forgetGuards();
    asAcademic($user)->getJson('/api/v1/me/notifications?unread=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.unread_count', 2);

    Auth::forgetGuards();
    asAcademic($user)->postJson('/api/v1/me/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('data.marked_read', 2);

    Auth::forgetGuards();
    asAcademic($user)->getJson('/api/v1/me/notifications/unread-count')
        ->assertOk()
        ->assertJsonPath('data.count', 0);

    expect(DB::table('notifications')->where('id', $readId)->value('read_at'))->not->toBeNull();
});

it('menolak url eksternal pada notifikasi dan jatuh ke halaman notifikasi', function () {
    $user = ntfStudent(ntfOffering());
    $external = ntfNotification($user, ['data' => ['url' => 'https://evil.test/phish']]);
    $protocolRelative = ntfNotification($user, ['data' => ['url' => '//evil.test/phish']]);

    Auth::forgetGuards();
    $this->actingAs($user)->post("/notifikasi/{$external}/buka")->assertRedirect('/notifikasi');

    Auth::forgetGuards();
    $this->actingAs($user)->post("/notifikasi/{$protocolRelative}/buka")->assertRedirect('/notifikasi');
});

it('merender header dan halaman notifikasi untuk nol satu dan banyak notifikasi', function () {
    $user = ntfStudent(ntfOffering());

    Auth::forgetGuards();
    $this->actingAs($user)->get('/notifikasi')->assertOk()->assertSee('Belum ada notifikasi');

    ntfNotification($user);

    Auth::forgetGuards();
    $this->actingAs($user)->get('/notifikasi')->assertOk()->assertSee('Notifikasi Uji');

    foreach (range(1, 25) as $index) {
        ntfNotification($user, ['data' => ['title' => 'Notifikasi '.$index]]);
    }

    Auth::forgetGuards();
    $this->actingAs($user)->get('/notifikasi')->assertOk()->assertSee('Notifikasi 19');
    Auth::forgetGuards();
    $this->actingAs($user)->get('/notifikasi?page=2')->assertOk()->assertSee('Notifikasi 25');
});

it('menghapus notifikasi lama melalui command prune', function () {
    $user = ntfStudent(ntfOffering());
    $oldRead = ntfNotification($user, ['read_at' => now()->subDays(100), 'created_at' => now()->subDays(100)]);
    $oldUnread = ntfNotification($user, ['created_at' => now()->subDays(200)]);
    $newRead = ntfNotification($user, ['read_at' => now(), 'created_at' => now()->subDays(10)]);
    $newUnread = ntfNotification($user, ['created_at' => now()->subDays(10)]);

    $this->artisan('lms:prune-notifications')->assertSuccessful();

    $remaining = DB::table('notifications')->pluck('id')->all();

    expect($remaining)->toContain($newRead)
        ->and($remaining)->toContain($newUnread)
        ->and($remaining)->not->toContain($oldRead)
        ->and($remaining)->not->toContain($oldUnread);
});

it('tidak memiliki nama route ganda atau method controller yang hilang untuk notifikasi', function () {
    $routes = collect(Route::getRoutes())
        ->filter(fn (RoutingRoute $route) => str_contains(strtolower($route->uri()), 'notifikasi')
            || str_contains(strtolower($route->uri()), 'notification'))
        ->values();

    $duplicateNames = $routes->map(fn (RoutingRoute $route) => $route->getName())->filter()->duplicates()->values();
    $duplicateMethods = $routes
        ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
            ->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => $method.' '.$route->uri()))
        ->duplicates()
        ->values();
    $invalidActions = $routes
        ->filter(fn (RoutingRoute $route) => $route->getControllerClass() !== null
            && (! class_exists($route->getControllerClass())
                || ! method_exists($route->getControllerClass(), $route->getActionMethod())))
        ->values();

    expect($duplicateNames)->toBeEmpty()
        ->and($duplicateMethods)->toBeEmpty()
        ->and($invalidActions)->toBeEmpty();
});
