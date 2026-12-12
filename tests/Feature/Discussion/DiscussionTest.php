<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\DiscussionReply;
use App\Models\DiscussionThread;
use App\Models\Enrollment;
use App\Models\Lecturer;
use App\Models\OfferingLecturer;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function dscOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2026/2027 Diskusi '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'DSC'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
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

function dscStudent(CourseOffering $offering, string $status = 'active'): User
{
    static $sequence = 0;
    $sequence++;
    $nim = '4104'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    $user = User::factory()->create([
        'email' => "dsc{$nim}@student.kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('mahasiswa');
    Student::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => 'Mahasiswa Diskusi '.$sequence,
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

function dscOutsider(): User
{
    static $sequence = 0;
    $sequence++;
    $nim = '4105'.str_pad((string) $sequence, 8, '0', STR_PAD_LEFT);
    $user = User::factory()->create([
        'email' => "dscout{$nim}@student.kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('mahasiswa');
    Student::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nim' => $nim,
        'full_name' => 'Mahasiswa Luar',
        'entry_year' => 2021,
    ]);

    return $user;
}

function dscLecturer(CourseOffering $offering, string $role = 'coordinator'): User
{
    static $sequence = 0;
    $sequence++;
    $user = User::factory()->create([
        'email' => "dsclect{$sequence}@kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('dosen');
    $lecturer = Lecturer::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nidn' => '0760'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
        'full_name' => 'Dosen Diskusi '.$sequence,
    ]);
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function dscUnassignedLecturer(): User
{
    static $sequence = 0;
    $sequence++;
    $user = User::factory()->create([
        'email' => "dscunassigned{$sequence}@kampus.test",
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('dosen');
    Lecturer::create([
        'user_id' => $user->id,
        'study_program_id' => studyProgram()->id,
        'nidn' => '0761'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
        'full_name' => 'Dosen Lain '.$sequence,
    ]);

    return $user;
}

function dscKaprodi(): User
{
    $user = User::factory()->create([
        'email' => 'dsc-kaprodi@kampus.test',
        'password' => TEST_PASSWORD,
    ]);
    $user->assignRole('kaprodi');

    return $user;
}

function dscThread(CourseOffering $offering, User $author, array $overrides = []): DiscussionThread
{
    return DiscussionThread::create(array_replace([
        'course_offering_id' => $offering->id,
        'user_id' => $author->id,
        'title' => 'Topik Diskusi Uji',
        'content' => 'Isi topik diskusi uji.',
        'status' => 'open',
    ], $overrides));
}

function dscReply(DiscussionThread $thread, User $author, ?DiscussionReply $parent = null, array $overrides = []): DiscussionReply
{
    return DiscussionReply::create(array_replace([
        'discussion_thread_id' => $thread->id,
        'user_id' => $author->id,
        'parent_reply_id' => $parent?->id,
        'content' => 'Isi balasan uji.',
    ], $overrides));
}

/**
 * @return array<string, User>
 */
function dscCast(CourseOffering $offering): array
{
    return [
        'coordinator' => dscLecturer($offering, 'coordinator'),
        'lecturer' => dscLecturer($offering, 'lecturer'),
        'assistant' => dscLecturer($offering, 'assistant'),
        'student' => dscStudent($offering),
        'dropped' => dscStudent($offering, 'dropped'),
        'outsider' => dscOutsider(),
        'unassigned' => dscUnassignedLecturer(),
        'admin_same' => makeAdminProdi(studyProgram()),
        'admin_other' => makeAdminProdi(otherProgram(), 'dsc-admin-other@kampus.test'),
        'super' => makeSuperAdmin(),
        'kaprodi' => dscKaprodi(),
    ];
}

it('menegakkan matriks akses daftar dan pembuatan topik diskusi', function () {
    $offering = dscOffering('active');
    $cast = dscCast($offering);
    $indexUrl = "/api/v1/course-offerings/{$offering->id}/discussions";
    $payload = ['title' => 'Topik Baru', 'content' => 'Isi topik baru.'];

    $allowedView = ['coordinator', 'lecturer', 'assistant', 'student', 'admin_same', 'super'];

    foreach ($allowedView as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->getJson($indexUrl)->assertOk();
    }

    foreach (['dropped', 'outsider', 'unassigned', 'admin_other', 'kaprodi'] as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->getJson($indexUrl)->assertForbidden();
    }

    foreach (['coordinator', 'lecturer', 'assistant', 'student'] as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson($indexUrl, $payload)->assertCreated();
    }

    foreach (['dropped', 'outsider', 'unassigned', 'admin_same', 'admin_other', 'super', 'kaprodi'] as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson($indexUrl, $payload)->assertForbidden();
    }
});

it('menegakkan matriks akses edit hapus dan moderasi', function () {
    $offering = dscOffering('active');
    $cast = dscCast($offering);

    $studentThread = dscThread($offering, $cast['student']);
    $lecturerThread = dscThread($offering, $cast['lecturer']);
    $assistantThread = dscThread($offering, $cast['assistant']);
    $coordinatorThread = dscThread($offering, $cast['coordinator']);

    Auth::forgetGuards();
    asAcademic($cast['student'])->putJson("/api/v1/discussions/{$studentThread->id}", ['title' => 'Judul Baru'])->assertOk();
    Auth::forgetGuards();
    asAcademic($cast['lecturer'])->putJson("/api/v1/discussions/{$lecturerThread->id}", ['content' => 'Isi baru.'])->assertOk();
    Auth::forgetGuards();
    asAcademic($cast['assistant'])->putJson("/api/v1/discussions/{$assistantThread->id}", ['content' => 'Isi asisten.'])->assertOk();

    Auth::forgetGuards();
    asAcademic($cast['student'])->putJson("/api/v1/discussions/{$coordinatorThread->id}", ['title' => 'Tidak Boleh'])->assertForbidden();
    Auth::forgetGuards();
    asAcademic($cast['coordinator'])->putJson("/api/v1/discussions/{$studentThread->id}", ['title' => 'Tidak Boleh'])->assertForbidden();

    $deleteOwn = dscThread($offering, $cast['student']);
    Auth::forgetGuards();
    asAcademic($cast['student'])->deleteJson("/api/v1/discussions/{$deleteOwn->id}")->assertNoContent();

    $guardedThread = dscThread($offering, $cast['student']);
    Auth::forgetGuards();
    asAcademic($cast['student'])->deleteJson("/api/v1/discussions/{$guardedThread->id}")->assertNoContent();

    Auth::forgetGuards();
    asAcademic($cast['student'])->deleteJson("/api/v1/discussions/{$coordinatorThread->id}")->assertForbidden();

    $moderated = dscThread($offering, $cast['student']);
    Auth::forgetGuards();
    asAcademic($cast['coordinator'])->deleteJson("/api/v1/discussions/{$moderated->id}")->assertNoContent();

    $closeable = dscThread($offering, $cast['student']);
    Auth::forgetGuards();
    asAcademic($cast['coordinator'])->postJson("/api/v1/discussions/{$closeable->id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
    Auth::forgetGuards();
    asAcademic($cast['coordinator'])->postJson("/api/v1/discussions/{$closeable->id}/reopen")->assertOk()->assertJsonPath('data.status', 'open');

    foreach (['student', 'assistant', 'kaprodi'] as $role) {
        $thread = dscThread($offering, $cast['student']);
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson("/api/v1/discussions/{$thread->id}/close")->assertForbidden();
    }

    foreach (['admin_same', 'super'] as $role) {
        $thread = dscThread($offering, $cast['student']);
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson("/api/v1/discussions/{$thread->id}/close")->assertOk();
    }
});

it('menegakkan akses balasan untuk setiap peran', function () {
    $offering = dscOffering('active');
    $cast = dscCast($offering);
    $thread = dscThread($offering, $cast['coordinator']);
    $url = "/api/v1/discussions/{$thread->id}/replies";

    foreach (['coordinator', 'lecturer', 'assistant', 'student'] as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson($url, ['content' => 'Balasan dari '.$role])->assertCreated();
    }

    foreach (['dropped', 'outsider', 'unassigned', 'admin_same', 'super', 'kaprodi'] as $role) {
        Auth::forgetGuards();
        asAcademic($cast[$role])->postJson($url, ['content' => 'Tidak boleh'])->assertForbidden();
    }

    $reply = dscReply($thread, $cast['student']);
    Auth::forgetGuards();
    asAcademic($cast['student'])->putJson("/api/v1/discussion-replies/{$reply->id}", ['content' => 'Perbaikan.'])->assertOk();

    Auth::forgetGuards();
    asAcademic($cast['lecturer'])->putJson("/api/v1/discussion-replies/{$reply->id}", ['content' => 'Bukan milik.'])->assertForbidden();

    Auth::forgetGuards();
    asAcademic($cast['coordinator'])->deleteJson("/api/v1/discussion-replies/{$reply->id}")->assertNoContent();
});

it('membuka halaman web diskusi untuk peran yang berhak dan menolak yang lain', function () {
    $offering = dscOffering('active');
    $cast = dscCast($offering);
    $thread = dscThread($offering, $cast['student']);
    $indexUrl = "/kelas-saya/{$offering->id}/diskusi";
    $showUrl = "/kelas-saya/{$offering->id}/diskusi/{$thread->id}";

    foreach (['coordinator', 'lecturer', 'assistant', 'student', 'admin_same', 'super'] as $role) {
        Auth::forgetGuards();
        $this->actingAs($cast[$role])->get($indexUrl)->assertOk();
        Auth::forgetGuards();
        $this->actingAs($cast[$role])->get($showUrl)->assertOk();
    }

    foreach (['dropped', 'outsider', 'unassigned', 'admin_other', 'kaprodi'] as $role) {
        Auth::forgetGuards();
        $this->actingAs($cast[$role])->get($indexUrl)->assertForbidden();
    }
});

it('menolak forum pada kelas draft', function () {
    $offering = dscOffering('draft');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering);

    Auth::forgetGuards();
    asAcademic($coordinator)->getJson("/api/v1/course-offerings/{$offering->id}/discussions")->assertForbidden();
    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/course-offerings/{$offering->id}/discussions", [
        'title' => 'Topik',
        'content' => 'Isi.',
    ])->assertForbidden();

    Auth::forgetGuards();
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/diskusi")->assertForbidden();
});

it('membatasi kelas selesai hanya untuk membaca kecuali moderasi', function () {
    $offering = dscOffering('completed');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering, 'completed');
    $thread = dscThread($offering, $student);

    Auth::forgetGuards();
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/discussions")->assertOk();
    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/course-offerings/{$offering->id}/discussions", [
        'title' => 'Topik Baru',
        'content' => 'Tidak boleh.',
    ])->assertForbidden();
    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Tidak boleh.'])->assertForbidden();
    Auth::forgetGuards();
    asAcademic($student)->putJson("/api/v1/discussions/{$thread->id}", ['title' => 'Tidak boleh'])->assertForbidden();

    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/discussions/{$thread->id}/close")->assertOk();
});

it('membatasi kelas dibatalkan hanya untuk membaca kecuali moderasi', function () {
    $offering = dscOffering('cancelled');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering);
    $thread = dscThread($offering, $student);

    Auth::forgetGuards();
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/discussions")->assertOk();
    Auth::forgetGuards();
    asAcademic($student)->getJson("/api/v1/discussions/{$thread->id}")->assertOk();
    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/course-offerings/{$offering->id}/discussions", [
        'title' => 'Topik Baru',
        'content' => 'Tidak boleh.',
    ])->assertForbidden();
    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Tidak boleh.'])
        ->assertForbidden();
    Auth::forgetGuards();
    asAcademic($student)->putJson("/api/v1/discussions/{$thread->id}", ['title' => 'Tidak boleh'])->assertForbidden();

    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/discussions/{$thread->id}/close")->assertOk();
});

it('menolak balasan pada topik tertutup dan mengizinkan setelah dibuka kembali', function () {
    $offering = dscOffering('active');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering);
    $thread = dscThread($offering, $student, ['status' => 'closed']);

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Tidak boleh.'])->assertStatus(422);

    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/discussions/{$thread->id}/reopen")->assertOk();

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Sekarang boleh.'])->assertCreated();
});

it('menolak balasan lintas topik dan balasan atas balasan anak', function () {
    $offering = dscOffering('active');
    $student = dscStudent($offering);
    $thread = dscThread($offering, $student);
    $otherThread = dscThread($offering, $student);
    $parent = dscReply($thread, $student);
    $child = dscReply($thread, $student, $parent);

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", [
        'content' => 'Lintas topik.',
        'parent_reply_id' => dscReply($otherThread, $student)->id,
    ])->assertStatus(422)->assertJsonValidationErrors('parent_reply_id');

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", [
        'content' => 'Balasan atas anak.',
        'parent_reply_id' => $child->id,
    ])->assertStatus(422)->assertJsonValidationErrors('parent_reply_id');
});

it('menampilkan placeholder balasan terhapus yang punya anak dan menyembunyikan topik terhapus', function () {
    $offering = dscOffering('active');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering);
    $thread = dscThread($offering, $student);
    $parent = dscReply($thread, $student, null, ['content' => 'Balasan induk.']);
    dscReply($thread, $coordinator, $parent, ['content' => 'Balasan anak.']);
    $parent->delete();

    Auth::forgetGuards();
    $this->actingAs($coordinator)->get("/kelas-saya/{$offering->id}/diskusi/{$thread->id}")
        ->assertOk()
        ->assertSee('[balasan dihapus]')
        ->assertSee('Balasan anak.');

    $thread->delete();

    Auth::forgetGuards();
    $this->actingAs($coordinator)->get("/kelas-saya/{$offering->id}/diskusi/{$thread->id}")->assertNotFound();
});

it('memvalidasi panjang dan meng-escape HTML pada konten', function () {
    $offering = dscOffering('active');
    $student = dscStudent($offering);
    $url = "/api/v1/course-offerings/{$offering->id}/discussions";

    Auth::forgetGuards();
    asAcademic($student)->postJson($url, ['title' => 'ab', 'content' => 'Isi.'])->assertStatus(422);

    Auth::forgetGuards();
    asAcademic($student)->postJson($url, ['title' => str_repeat('a', 201), 'content' => 'Isi.'])->assertStatus(422);

    Auth::forgetGuards();
    asAcademic($student)->postJson($url, ['title' => 'Judul Valid', 'content' => str_repeat('a', 5001)])->assertStatus(422);

    $thread = dscThread($offering, $student, ['content' => '<script>alert("xss")</script>']);

    Auth::forgetGuards();
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/diskusi/{$thread->id}")
        ->assertOk()
        ->assertSee('<script>alert("xss")</script>')
        ->assertDontSee('<script>alert("xss")</script>', false);

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => str_repeat('b', 3001)])
        ->assertStatus(422);
});

it('membatasi jumlah query pada daftar topik dan halaman topik', function () {
    $offering = dscOffering('active');
    $student = dscStudent($offering);

    foreach (range(1, 21) as $index) {
        $thread = dscThread($offering, $student, ['title' => 'Topik '.$index]);
        dscReply($thread, $student, null, ['content' => 'Balasan '.$index]);
    }

    $thread = DiscussionThread::query()->first();

    Auth::forgetGuards();
    $this->actingAs($student);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get("/kelas-saya/{$offering->id}/diskusi")->assertOk();
    $indexQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get("/kelas-saya/{$offering->id}/diskusi/{$thread->id}")->assertOk();
    $showQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($indexQueries)->toBeLessThanOrEqual(20)
        ->and($showQueries)->toBeLessThanOrEqual(25);

    Auth::forgetGuards();
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/diskusi")
        ->assertOk()
        ->assertSee('page=2', false);
});

it('mengurutkan topik berdasarkan aktivitas terakhir dan mengabaikan balasan terhapus', function () {
    $offering = dscOffering('active');
    $student = dscStudent($offering);

    $recent = dscThread($offering, $student, ['title' => 'Topik Balasan Terbaru']);
    $noReply = dscThread($offering, $student, ['title' => 'Topik Tanpa Balasan']);
    $older = dscThread($offering, $student, ['title' => 'Topik Balasan Lama']);
    $deleted = dscThread($offering, $student, ['title' => 'Topik Balasan Terhapus']);

    $recentReply = dscReply($recent, $student);
    $olderReply = dscReply($older, $student);
    $deletedReply = dscReply($deleted, $student);

    DB::table('discussion_threads')->where('id', $recent->id)->update(['created_at' => '2026-01-01 08:00:00', 'updated_at' => '2026-01-01 08:00:00']);
    DB::table('discussion_threads')->where('id', $noReply->id)->update(['created_at' => '2026-01-03 09:00:00', 'updated_at' => '2026-01-03 09:00:00']);
    DB::table('discussion_threads')->where('id', $older->id)->update(['created_at' => '2026-01-01 09:00:00', 'updated_at' => '2026-01-01 09:00:00']);
    DB::table('discussion_threads')->where('id', $deleted->id)->update(['created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-01 10:00:00']);

    DB::table('discussion_replies')->where('id', $recentReply->id)->update(['created_at' => '2026-01-03 10:00:00', 'updated_at' => '2026-01-03 10:00:00']);
    DB::table('discussion_replies')->where('id', $olderReply->id)->update(['created_at' => '2026-01-02 10:00:00', 'updated_at' => '2026-01-02 10:00:00']);
    DB::table('discussion_replies')->where('id', $deletedReply->id)->update(['created_at' => '2026-01-04 10:00:00', 'updated_at' => '2026-01-04 10:00:00']);

    $deletedReply->delete();

    Auth::forgetGuards();
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}/diskusi")
        ->assertOk()
        ->assertSeeInOrder([
            'Topik Balasan Terbaru',
            'Topik Tanpa Balasan',
            'Topik Balasan Lama',
            'Topik Balasan Terhapus',
        ]);
});

it('membatasi pembuatan topik dan balasan menjadi 10 per menit', function () {
    $offering = dscOffering('active');
    $student = dscStudent($offering);
    $url = "/api/v1/course-offerings/{$offering->id}/discussions";

    foreach (range(1, 10) as $index) {
        Auth::forgetGuards();
        asAcademic($student)->postJson($url, ['title' => 'Topik '.$index, 'content' => 'Isi '.$index])
            ->assertCreated();
    }

    Auth::forgetGuards();
    asAcademic($student)->postJson($url, ['title' => 'Topik ke-11', 'content' => 'Isi ke-11'])
        ->assertStatus(429);

    $thread = DiscussionThread::query()->first();
    $replier = dscStudent($offering);

    foreach (range(1, 10) as $index) {
        Auth::forgetGuards();
        asAcademic($replier)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Balasan '.$index])
            ->assertCreated();
    }

    Auth::forgetGuards();
    asAcademic($replier)->postJson("/api/v1/discussions/{$thread->id}/replies", ['content' => 'Balasan ke-11'])
        ->assertStatus(429);
});

it('mencatat audit hanya untuk tindakan moderasi', function () {
    $offering = dscOffering('active');
    $coordinator = dscLecturer($offering, 'coordinator');
    $student = dscStudent($offering);

    Auth::forgetGuards();
    $thread = asAcademic($student)->postJson("/api/v1/course-offerings/{$offering->id}/discussions", [
        'title' => 'Topik Audit',
        'content' => 'Isi audit.',
    ])->assertCreated()->json('data');

    Auth::forgetGuards();
    asAcademic($student)->postJson("/api/v1/discussions/{$thread['id']}/replies", ['content' => 'Balasan audit.'])
        ->assertCreated();

    expect(DB::table('audit_logs')->where('action', 'like', 'discussion.%')->count())->toBe(0);

    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/discussions/{$thread['id']}/close")->assertOk();
    Auth::forgetGuards();
    asAcademic($coordinator)->postJson("/api/v1/discussions/{$thread['id']}/reopen")->assertOk();
    Auth::forgetGuards();
    asAcademic($coordinator)->deleteJson("/api/v1/discussions/{$thread['id']}")->assertNoContent();

    $actions = DB::table('audit_logs')->where('action', 'like', 'discussion.%')->pluck('action')->all();

    expect($actions)->toContain('discussion.thread_closed')
        ->and($actions)->toContain('discussion.thread_reopened')
        ->and($actions)->toContain('discussion.deleted_by_moderator');
});

it('tidak memiliki nama route ganda atau method controller yang hilang untuk diskusi', function () {
    $routes = collect(Route::getRoutes())
        ->filter(fn (RoutingRoute $route) => str_contains(strtolower($route->uri()), 'diskusi')
            || str_contains(strtolower($route->uri()), 'discussion'))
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
