<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

require_once __DIR__.'/HubTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('hanya menampilkan kelas yang boleh dilihat, topik tidak terhapus, urut terbaru', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $student = hubStudent('231000000021', $si);
    $author = hubStudent('231000000022', $si, 'Penulis Topik');

    $mine = hubOffering($si, ['code' => 'DISC101']);
    $draft = hubOffering($si, ['code' => 'DRAF201', 'status' => 'draft']);
    $foreign = hubOffering($si, ['code' => 'FORE201']);
    rptEnroll($mine, $student->student);
    rptEnroll($draft, $student->student);
    rptEnroll($foreign, $author->student);

    hubThread($mine, $author, 'Topik Lama', '2026-01-01 08:00:00');
    hubThread($mine, $author, 'Topik Baru', '2026-02-01 08:00:00');
    hubThread($mine, $author, 'Topik Dihapus', '2026-03-01 08:00:00')->delete();
    hubThread($draft, $author, 'Topik Kelas Draf');
    hubThread($foreign, $author, 'Topik Kelas Asing');
    $replied = hubThread($mine, $author, 'Topik Berbalas', '2026-01-15 08:00:00');
    hubReply($replied, $author);

    $response = rptWeb($student, '/diskusi')->assertOk()
        ->assertSee('DISC101')->assertDontSee('DRAF201')->assertDontSee('FORE201')
        ->assertDontSee('Topik Dihapus')->assertDontSee('Topik Kelas Draf')->assertDontSee('Topik Kelas Asing')
        ->assertSee(route('my-classes.discussions.index', $mine), false);

    $threads = collect($response->viewData('threads'));
    expect($threads->pluck('title')->all())->toBe(['Topik Baru', 'Topik Berbalas', 'Topik Lama'])
        ->and($threads->firstWhere('title', 'Topik Berbalas')['replies_count'])->toBe(1);

    $class = collect($response->viewData('classes'))->firstWhere('offering_id', $mine->id);
    expect($class['threads_count'])->toBe(3);
});

it('membatasi 20 topik dan menjaga jumlah query tetap saat data bertambah', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $student = hubStudent('231000000023', $si);
    $author = rptUser('');

    $seed = function (int $classes) use ($si, $student, $author) {
        foreach (range(1, $classes) as $i) {
            $offering = hubOffering($si);
            rptEnroll($offering, $student->student);

            foreach (range(1, 3) as $n) {
                hubReply(hubThread($offering, $author, "Topik {$i}-{$n}"), $author);
            }
        }
    };

    $measure = fn (): int => rptQueryCount(fn () => rptWeb($student, '/diskusi')->assertOk());

    $seed(2);
    $measure(); // pemanasan: cache izin Spatie dimuat sekali
    $small = $measure();
    $seed(12);
    $large = $measure();

    expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(25);
    expect(rptWeb($student, '/diskusi')->viewData('threads'))->toHaveCount(20);
});

it('menampilkan keadaan kosong dan menolak peran lain serta tamu', function () {
    rptSemester(['is_active' => true]);

    rptWeb(hubStudent('231000000024', rptProgram('SI')), '/diskusi')
        ->assertOk()->assertSee('Belum ada kelas');

    $si = rptProgram('SI');
    foreach (['super_admin', 'admin_prodi', 'kaprodi'] as $role) {
        rptWeb(rptUser($role, $si), '/diskusi')->assertForbidden();
    }

    Auth::forgetGuards();
    $this->get('/diskusi')->assertRedirect(route('login'));
});

it('dosen melihat forum kelas yang diampu saja', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $lecturer = hubLecturer('Dosen Diskusi', $si);
    $taught = hubOffering($si, ['code' => 'LDSC101']);
    hubOffering($si, ['code' => 'NOTM101']);
    rptTeach($taught, $lecturer->lecturer);

    rptWeb($lecturer, '/diskusi')->assertOk()->assertSee('LDSC101')->assertDontSee('NOTM101');
});
