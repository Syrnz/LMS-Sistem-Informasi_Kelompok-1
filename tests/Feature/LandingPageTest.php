<?php

use App\Models\Announcement;
use App\Models\AnnouncementCategory;
use App\Models\Event;
use Database\Seeders\LandingShowcaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00', 'UTC'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('shows published events and program announcements with their categories', function () {
    $creator = makeSuperAdmin();
    $category = AnnouncementCategory::factory()->create([
        'name' => 'Akademik',
        'slug' => 'akademik',
    ]);

    Event::factory()->create([
        'title' => 'Seminar Sistem Informasi',
        'event_type' => 'seminar',
        'status' => 'published',
        'created_by' => $creator->id,
        'start_at' => now()->addDays(3),
        'end_at' => now()->addDays(3)->addHours(2),
    ]);
    Announcement::factory()->create([
        'title' => 'Jadwal Perwalian',
        'category_id' => $category->id,
        'scope' => 'program',
        'status' => 'published',
        'published_at' => now()->subDay(),
        'created_by' => $creator->id,
    ]);

    $response = $this->get(route('landing'))->assertOk()
        ->assertSee('Seminar & Event Prodi')
        ->assertSee('Seminar Sistem Informasi')
        ->assertSee('Pengumuman Prodi')
        ->assertSee('Jadwal Perwalian')
        ->assertSee('Akademik');

    expect($response->viewData('events'))->toHaveCount(1)
        ->and($response->viewData('announcements'))->toHaveCount(1);
});

it('does not expose drafts, expired items, or soft-deleted items publicly', function () {
    $creator = makeSuperAdmin();

    Event::factory()->create([
        'title' => 'Kegiatan Draf Rahasia',
        'status' => 'draft',
        'created_by' => $creator->id,
    ]);
    Event::factory()->create([
        'title' => 'Kegiatan Terhapus',
        'status' => 'published',
        'created_by' => $creator->id,
    ])->delete();

    Announcement::factory()->create([
        'title' => 'Pengumuman Draf Rahasia',
        'scope' => 'program',
        'status' => 'draft',
        'created_by' => $creator->id,
    ]);
    Announcement::factory()->create([
        'title' => 'Pengumuman Kedaluwarsa',
        'scope' => 'program',
        'status' => 'published',
        'published_at' => now()->subDay(),
        'expires_at' => now()->subSecond(),
        'created_by' => $creator->id,
    ]);
    Announcement::factory()->create([
        'title' => 'Pengumuman Terhapus',
        'scope' => 'program',
        'status' => 'published',
        'published_at' => now()->subDay(),
        'created_by' => $creator->id,
    ])->delete();

    $this->get(route('landing'))
        ->assertOk()
        ->assertDontSee('Kegiatan Draf Rahasia')
        ->assertDontSee('Kegiatan Terhapus')
        ->assertDontSee('Pengumuman Draf Rahasia')
        ->assertDontSee('Pengumuman Kedaluwarsa')
        ->assertDontSee('Pengumuman Terhapus');
});

it('limits public landing lists to six items', function () {
    $creator = makeSuperAdmin();
    Event::factory()->count(7)->create([
        'created_by' => $creator->id,
        'status' => 'published',
    ]);
    Announcement::factory()->count(7)->create([
        'created_by' => $creator->id,
        'scope' => 'program',
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);

    $response = $this->get(route('landing'))->assertOk();

    expect($response->viewData('events'))->toHaveCount(6)
        ->and($response->viewData('announcements'))->toHaveCount(6);
});

it('seeds idempotent showcase content using valid event types and categories', function () {
    makeSuperAdmin();

    $this->seed(LandingShowcaseSeeder::class);
    $this->seed(LandingShowcaseSeeder::class);

    expect(Event::query()->count())->toBe(4)
        ->and(Announcement::query()->count())->toBe(4)
        ->and(AnnouncementCategory::query()->count())->toBe(3);

    $this->get(route('landing'))
        ->assertOk()
        ->assertSee('Seminar Nasional: Transformasi Digital')
        ->assertSee('Pendaftaran Seminar dan Workshop Sistem Informasi Dibuka');
});
