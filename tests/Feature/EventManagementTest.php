<?php

use App\Models\Event;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
});

function eventManagementPayload(array $overrides = []): array
{
    return array_replace([
        'title' => 'Seminar Sistem Informasi',
        'description' => 'Seminar mengenai tata kelola sistem informasi.',
        'event_type' => 'seminar',
        'organizer' => 'Program Studi Sistem Informasi',
        'location' => 'Universitas Trunojoyo Madura',
        'start_at' => now('Asia/Jakarta')->addDays(7)->format('Y-m-d\TH:i'),
        'end_at' => now('Asia/Jakarta')->addDays(7)->addHours(2)->format('Y-m-d\TH:i'),
        'registration_required' => '0',
        'status' => 'draft',
    ], $overrides);
}

it('creates, updates, publishes, and soft-deletes an event', function () {
    $admin = makeSuperAdmin();

    $this->actingAs($admin)
        ->get(route('admin.events.create'))
        ->assertOk()
        ->assertSee('Tambah Kegiatan');

    $this->actingAs($admin)
        ->post(route('admin.events.store'), eventManagementPayload())
        ->assertRedirect(route('admin.events.index'))
        ->assertSessionHas('status', 'Kegiatan berhasil disimpan sebagai draf.');

    $event = Event::query()->where('title', 'Seminar Sistem Informasi')->firstOrFail();

    $this->get(route('admin.events.edit', $event))
        ->assertOk()
        ->assertSee('Seminar Sistem Informasi');

    $this->put(route('admin.events.update', $event), eventManagementPayload([
        'title' => 'Seminar Sistem Informasi Terbaru',
    ]))->assertRedirect(route('admin.events.index'));

    expect($event->fresh()->title)->toBe('Seminar Sistem Informasi Terbaru');

    $this->post(route('admin.events.publish', $event))
        ->assertRedirect()
        ->assertSessionHas('status', 'Kegiatan berhasil diterbitkan.');
    expect($event->fresh()->status)->toBe('published');
    $this->get(route('events.index'))->assertOk()->assertSee('Seminar Sistem Informasi Terbaru');

    $this->delete(route('admin.events.destroy', $event))
        ->assertRedirect(route('admin.events.index'));

    $this->assertSoftDeleted('events', ['id' => $event->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'event.published', 'entity_id' => $event->id]);
});

it('rejects invalid event time ranges', function () {
    $admin = makeSuperAdmin();
    $start = now('Asia/Jakarta')->addDays(4);

    $this->actingAs($admin)
        ->post(route('admin.events.store'), eventManagementPayload([
            'start_at' => $start->format('Y-m-d\TH:i'),
            'end_at' => $start->copy()->subHour()->format('Y-m-d\TH:i'),
        ]))
        ->assertSessionHasErrors('end_at');
});

it('denies event management to roles without the permission', function () {
    $student = makeStudentUser('231422100401');
    $student->assignRole('mahasiswa');
    $lecturer = makeLecturerUser('0712345604');
    $lecturer->assignRole('dosen');

    foreach ([$student, $lecturer] as $user) {
        $this->actingAs($user)
            ->get(route('admin.events.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.events.store'), eventManagementPayload())
            ->assertForbidden();
    }
});
