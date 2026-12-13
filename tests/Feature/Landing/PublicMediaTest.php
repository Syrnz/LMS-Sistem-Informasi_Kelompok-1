<?php

use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\Event;
use App\Models\MediaFile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('supabase');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(
        fn () => 'https://storage.example.test/signed/image.jpg?signature=temporary',
    );
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'UTC'));
});

afterEach(function () {
    Carbon::setTestNow();
});

/** Berkas media uji. Semua nama berprefiks pmd agar tidak bentrok antar berkas tes. */
function pmdMedia(string $purpose = 'announcement', string $mime = 'image/jpeg', ?User $uploader = null): MediaFile
{
    $buckets = [
        'announcement' => 'lms-announcements',
        'event_poster' => 'lms-event-posters',
        'material' => 'lms-materials',
        'submission' => 'lms-submissions',
        'quiz_asset' => 'lms-quiz-assets',
    ];

    return MediaFile::create([
        'uploaded_by' => ($uploader ?? User::factory()->create())->id,
        'bucket' => $buckets[$purpose] ?? 'lms-materials',
        'purpose' => $purpose,
        'path' => '2026/12/'.Str::uuid().'.jpg',
        'original_name' => 'rahasia.jpg',
        'mime_type' => $mime,
        'size_bytes' => 1024,
        'checksum' => hash('sha256', (string) Str::uuid()),
    ]);
}

/** @param array<string, mixed> $override */
function pmdAnnouncement(?MediaFile $cover = null, array $override = []): Announcement
{
    return Announcement::factory()->create($override + [
        'title' => 'Pengumuman '.Str::random(6),
        'scope' => 'program',
        'status' => 'published',
        'published_at' => now()->subHour(),
        'cover_media_file_id' => $cover?->id,
        'created_by' => User::factory()->create()->id,
    ]);
}

/** @param array<string, mixed> $override */
function pmdEvent(?MediaFile $poster = null, array $override = []): Event
{
    return Event::factory()->create($override + [
        'title' => 'Kegiatan '.Str::random(6),
        'status' => 'published',
        'poster_media_file_id' => $poster?->id,
        'created_by' => User::factory()->create()->id,
    ]);
}

function pmdImage(string $name = 'gambar.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 640, 360);
}

it('melayani sampul pengumuman publik dan poster kegiatan publik sebagai redirect bertanda tangan', function () {
    $cover = pmdMedia('announcement');
    $poster = pmdMedia('event_poster');
    pmdAnnouncement($cover);
    pmdEvent($poster);

    foreach ([$cover, $poster] as $media) {
        $response = $this->get(route('media.public', $media))
            ->assertStatus(302)
            ->assertRedirect('https://storage.example.test/signed/image.jpg?signature=temporary');

        expect($response->headers->get('Cache-Control'))
            ->toContain('public')
            ->toContain('max-age=120');
    }
});

it('mengembalikan 404 untuk setiap berkas yang tidak tampil publik', function () {
    $owner = User::factory()->create();
    $cases = [];

    $cases['pengumuman draft'] = pmdAnnouncement(pmdMedia(uploader: $owner), ['status' => 'draft']);
    $cases['pengumuman terbit masa depan'] = pmdAnnouncement(pmdMedia(uploader: $owner), ['published_at' => now()->addDay()]);
    $cases['pengumuman kedaluwarsa'] = pmdAnnouncement(pmdMedia(uploader: $owner), ['expires_at' => now()->subSecond()]);
    $cases['pengumuman terhapus'] = tap(pmdAnnouncement(pmdMedia(uploader: $owner)))->delete();
    $cases['pengumuman scope course'] = pmdAnnouncement(pmdMedia(uploader: $owner), ['scope' => 'course']);
    $cases['kegiatan draft'] = pmdEvent(pmdMedia('event_poster', uploader: $owner), ['status' => 'draft']);
    $cases['kegiatan cancelled'] = pmdEvent(pmdMedia('event_poster', uploader: $owner), ['status' => 'cancelled']);
    $cases['kegiatan completed'] = pmdEvent(pmdMedia('event_poster', uploader: $owner), ['status' => 'completed']);
    $cases['kegiatan terhapus'] = tap(pmdEvent(pmdMedia('event_poster', uploader: $owner)))->delete();
    $cases['berkas bukan gambar'] = pmdAnnouncement(pmdMedia('announcement', 'application/pdf', $owner));
    $cases['purpose lain'] = pmdAnnouncement(pmdMedia('material', 'image/jpeg', $owner));

    // Lampiran pengumuman publik (bukan sampul) tidak boleh dilayani.
    $attachmentMedia = pmdMedia('announcement', uploader: $owner);
    $publicAnnouncement = pmdAnnouncement(null);
    AnnouncementAttachment::create([
        'announcement_id' => $publicAnnouncement->id,
        'media_file_id' => $attachmentMedia->id,
        'created_at' => now(),
    ]);

    foreach ($cases as $label => $record) {
        $media = $record instanceof Announcement ? $record->coverMedia : $record->posterMedia;
        $this->get(route('media.public', $media))->assertNotFound("Kasus {$label} seharusnya 404");
    }

    $this->get(route('media.public', $attachmentMedia))
        ->assertNotFound('Lampiran tidak boleh dilayani route publik');
    $this->get('/media-publik/'.Str::uuid())->assertNotFound('Id tidak dikenal harus 404');
});

it('paritas dua arah: yang tampil di landing bisa dibuka, yang tidak tampil ditolak', function () {
    $cover = pmdMedia();
    $draftCover = pmdMedia();
    $poster = pmdMedia('event_poster');
    $completedPoster = pmdMedia('event_poster');

    $published = pmdAnnouncement($cover, ['title' => 'Tampil di Landing']);
    $draft = pmdAnnouncement($draftCover, ['title' => 'Tidak Tampil', 'status' => 'draft']);
    pmdEvent($poster, ['title' => 'Event Tampil']);
    pmdEvent($completedPoster, ['title' => 'Event Selesai', 'status' => 'completed']);

    $landing = $this->get(route('landing'))->assertOk();
    $titles = $landing->viewData('announcements')->pluck('title')
        ->merge($landing->viewData('events')->pluck('title'));

    expect($titles)->toContain('Tampil di Landing')->toContain('Event Tampil')
        ->not->toContain('Tidak Tampil')->not->toContain('Event Selesai');

    foreach ([[$cover, true], [$draftCover, false], [$poster, true], [$completedPoster, false]] as [$media, $visible]) {
        $this->get(route('media.public', $media))->assertStatus($visible ? 302 : 404);
    }
});

it('menampilkan gambar di landing page dengan alt judul dan tanpa gambar rusak', function () {
    $cover = pmdMedia();
    $poster = pmdMedia('event_poster');
    pmdAnnouncement($cover, ['title' => 'Judul Sampul']);
    pmdEvent($poster, ['title' => 'Judul Poster']);
    pmdAnnouncement(null, ['title' => 'Tanpa Gambar']);

    $html = $this->get(route('landing'))->assertOk()->getContent();

    expect(substr_count($html, '<img'))->toBe(2)
        ->and($html)->toContain(route('media.public', $cover))
        ->and($html)->toContain(route('media.public', $poster))
        ->and($html)->toContain('alt="Judul Sampul"')
        ->and($html)->toContain('alt="Judul Poster"')
        ->and($html)->toContain('Tanpa Gambar');
});

it('merender landing tanpa data dan tanpa gambar', function () {
    $html = $this->get(route('landing'))->assertOk()->getContent();

    expect(substr_count($html, '<img'))->toBe(0)
        ->and($html)->toContain('Belum ada seminar atau event prodi');
});

it('tidak menambah jumlah query landing saat item bergambar bertambah', function () {
    $measure = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('landing'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    pmdAnnouncement(pmdMedia());
    pmdEvent(pmdMedia('event_poster'));
    $measure();
    $small = $measure();

    foreach (range(1, 6) as $i) {
        pmdAnnouncement(pmdMedia(), ['title' => "Pengumuman {$i}"]);
        pmdEvent(pmdMedia('event_poster'), ['title' => "Kegiatan {$i}"]);
    }
    $large = $measure();

    expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(20);
});

it('menampilkan gambar inline di halaman pengumuman dan kegiatan internal', function () {
    $admin = makeSuperAdmin();
    $cover = pmdMedia(uploader: $admin);
    $poster = pmdMedia('event_poster', uploader: $admin);
    pmdAnnouncement($cover, ['title' => 'Pengumuman Internal']);
    pmdEvent($poster, ['title' => 'Kegiatan Internal']);

    foreach ([1, 2] as $i) {
        pmdAnnouncement(pmdMedia(uploader: $admin), ['title' => "Pengumuman Lain {$i}"]);
        pmdEvent(pmdMedia('event_poster', uploader: $admin), ['title' => "Kegiatan Lain {$i}"]);
    }

    Auth::forgetGuards();
    $announcements = $this->actingAs($admin)->get(route('announcements.index'))->assertOk();
    $announcements->assertSee('<img', false)
        ->assertSee(route('media.download', $cover), false)
        ->assertSee('Pengumuman Internal');

    Auth::forgetGuards();
    $events = $this->actingAs($admin)->get(route('events.index'))->assertOk();
    $events->assertSee('<img', false)
        ->assertSee(route('media.download', $poster), false)
        ->assertSee('Kegiatan Internal');

    // Query tetap saat jumlah item bergambar bertambah.
    $measure = function () use ($admin): int {
        Auth::forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('announcements.index'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $small = $measure();
    foreach (range(3, 8) as $i) {
        pmdAnnouncement(pmdMedia(uploader: $admin), ['title' => "Tambahan {$i}"]);
    }

    expect($measure())->toBe($small)->and($small)->toBeLessThanOrEqual(45);
});

it('menampilkan pratinjau gambar saat ini pada form admin', function () {
    $admin = makeSuperAdmin();
    $cover = pmdMedia(uploader: $admin);
    $poster = pmdMedia('event_poster', uploader: $admin);
    $announcement = pmdAnnouncement($cover);
    $event = pmdEvent($poster);

    Auth::forgetGuards();
    $this->actingAs($admin)->get(route('admin.announcements.edit', $announcement))
        ->assertOk()
        ->assertSee(route('media.download', $cover), false)
        ->assertSee('<img', false);

    Auth::forgetGuards();
    $this->actingAs($admin)->get(route('admin.events.edit', $event))
        ->assertOk()
        ->assertSee(route('media.download', $poster), false)
        ->assertSee('<img', false);
});

it('mengisi kolom sampul dan poster saat membuat dan mengubah', function () {
    $admin = makeSuperAdmin();

    Auth::forgetGuards();
    $this->actingAs($admin)->post(route('admin.announcements.store'), [
        'title' => 'Pengumuman Baru',
        'content' => 'Isi pengumuman baru.',
        'scope' => 'program',
        'status' => 'published',
        'cover' => pmdImage('sampul.jpg'),
    ])->assertRedirect(route('admin.announcements.index'));

    $announcement = Announcement::query()->where('title', 'Pengumuman Baru')->firstOrFail();
    expect($announcement->cover_media_file_id)->not->toBeNull();
    $this->assertDatabaseHas('media_files', ['id' => $announcement->cover_media_file_id, 'purpose' => 'announcement']);

    $oldAnnouncementCover = $announcement->cover_media_file_id;

    Auth::forgetGuards();
    $this->actingAs($admin)->put(route('admin.announcements.update', $announcement), [
        'title' => 'Pengumuman Baru',
        'content' => 'Isi pengumuman baru.',
        'scope' => 'program',
        'status' => 'published',
        'cover' => pmdImage('sampul-baru.jpg'),
    ])->assertRedirect(route('admin.announcements.index'));

    expect($announcement->refresh()->cover_media_file_id)->not->toBeNull()
        ->and($announcement->cover_media_file_id)->not->toBe($oldAnnouncementCover);

    Auth::forgetGuards();
    $this->actingAs($admin)->post(route('admin.events.store'), [
        'title' => 'Kegiatan Baru',
        'event_type' => 'seminar',
        'start_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'end_at' => now()->addDay()->addHours(2)->format('Y-m-d H:i:s'),
        'status' => 'published',
        'poster' => pmdImage('poster.jpg'),
    ])->assertRedirect(route('admin.events.index'));

    $event = Event::query()->where('title', 'Kegiatan Baru')->firstOrFail();
    expect($event->poster_media_file_id)->not->toBeNull();
    $this->assertDatabaseHas('media_files', ['id' => $event->poster_media_file_id, 'purpose' => 'event_poster']);

    $oldPoster = $event->poster_media_file_id;

    Auth::forgetGuards();
    $this->actingAs($admin)->put(route('admin.events.update', $event), [
        'title' => 'Kegiatan Baru',
        'start_at' => now()->addDay()->format('Y-m-d H:i:s'),
        'end_at' => now()->addDay()->addHours(2)->format('Y-m-d H:i:s'),
        'status' => 'published',
        'poster' => pmdImage('poster-baru.jpg'),
    ])->assertRedirect(route('admin.events.index'));

    expect($event->refresh()->poster_media_file_id)->not->toBeNull()
        ->and($event->poster_media_file_id)->not->toBe($oldPoster);
});

it('membatasi route publik 120 permintaan per menit per IP', function () {
    $cover = pmdMedia();
    pmdAnnouncement($cover);

    for ($i = 0; $i < 120; $i++) {
        $this->get(route('media.public', $cover))->assertStatus(302);
    }

    $this->get(route('media.public', $cover))->assertStatus(429);
});

it('tidak membocorkan metadata berkas dan tidak melonggarkan unduhan lama', function () {
    $cover = pmdMedia();
    pmdAnnouncement($cover);

    $response = $this->get(route('media.public', $cover))->assertStatus(302);
    $body = $response->getContent();

    expect($body)->not->toContain($cover->path)
        ->not->toContain($cover->original_name)
        ->not->toContain($cover->bucket)
        ->not->toContain((string) $cover->uploaded_by);

    Auth::forgetGuards();
    $this->get(route('media.download', $cover))->assertRedirect(route('login'));

    $route = Route::getRoutes()->getByName('media.public');
    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->not->toContain('auth')
        ->and($route->gatherMiddleware())->toContain('throttle:public-media');
});

it('tidak memiliki nama route ganda dan route media menunjuk method yang ada', function () {
    $names = [];
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if ($route->getName() !== null) {
            $names[$route->getName()][] = $route->uri();
        }

        if ($route->uri() === 'media-publik/{media_file}') {
            $checked++;
            $action = $route->getActionName();
            [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
            expect(class_exists($class))->toBeTrue("Kelas {$class} tidak ada")
                ->and(method_exists($class, $method))->toBeTrue("{$class}@{$method} tidak ada");
        }
    }

    expect(array_filter($names, fn (array $uris): bool => count($uris) > 1))->toBe([])
        ->and($checked)->toBe(1);
});
