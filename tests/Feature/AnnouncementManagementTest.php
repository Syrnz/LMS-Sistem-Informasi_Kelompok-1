<?php

use App\Models\Announcement;
use App\Models\AnnouncementAttachment;
use App\Models\AnnouncementCategory;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Storage\MediaStorage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Storage::fake('supabase');
});

function announcementManagementPayload(array $overrides = []): array
{
    return array_replace([
        'title' => 'Pengumuman Jadwal Akademik',
        'content' => 'Informasi akademik terbaru untuk mahasiswa.',
        'scope' => 'program',
        'status' => 'draft',
        'is_pinned' => '0',
    ], $overrides);
}

it('creates, updates, publishes, and soft-deletes an announcement', function () {
    $admin = makeSuperAdmin();
    $category = AnnouncementCategory::factory()->create();

    $this->actingAs($admin)
        ->get(route('admin.announcements.create'))
        ->assertOk()
        ->assertSee('Tambah Pengumuman');

    $this->actingAs($admin)
        ->post(route('admin.announcements.store'), announcementManagementPayload(['category_id' => $category->id]))
        ->assertRedirect(route('admin.announcements.index'))
        ->assertSessionHas('status', 'Pengumuman berhasil disimpan sebagai draf.');

    $announcement = Announcement::query()->where('title', 'Pengumuman Jadwal Akademik')->firstOrFail();

    $this->get(route('admin.announcements.edit', $announcement))
        ->assertOk()
        ->assertSee('Pengumuman Jadwal Akademik');

    $this->put(route('admin.announcements.update', $announcement), announcementManagementPayload([
        'title' => 'Jadwal Akademik Diperbarui',
        'category_id' => $category->id,
    ]))->assertRedirect(route('admin.announcements.index'));

    $announcement->refresh();
    expect($announcement->title)->toBe('Jadwal Akademik Diperbarui');

    $this->post(route('admin.announcements.publish', $announcement))
        ->assertRedirect()
        ->assertSessionHas('status', 'Pengumuman berhasil diterbitkan.');
    expect($announcement->fresh()->status)->toBe('published')
        ->and($announcement->fresh()->published_at)->not->toBeNull();

    $this->delete(route('admin.announcements.destroy', $announcement))
        ->assertRedirect(route('admin.announcements.index'));

    $this->assertSoftDeleted('announcements', ['id' => $announcement->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'announcement.published', 'entity_id' => $announcement->id]);
});

it('stores announcement attachments through private media storage', function () {
    $admin = makeSuperAdmin();
    $attachment = UploadedFile::fake()->createWithContent(
        'panduan.pdf',
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
    );

    $this->actingAs($admin)->post(route('admin.announcements.store'), announcementManagementPayload([
        'attachments' => [$attachment],
    ]))->assertRedirect(route('admin.announcements.index'));

    $announcement = Announcement::query()->firstOrFail();
    $media = $announcement->attachments()->with('mediaFile')->firstOrFail()->mediaFile;

    expect($media->purpose)->toBe('announcement')
        ->and($announcement->attachments)->toHaveCount(1);
    Storage::disk('supabase')->assertExists($media->path);

    $this->actingAs($admin)->put(
        route('admin.announcements.update', $announcement),
        announcementManagementPayload(['keep_attachment_ids_present' => '1']),
    )->assertRedirect(route('admin.announcements.index'));

    expect($announcement->attachments()->count())->toBe(0);
    Storage::disk('supabase')->assertMissing($media->path);
});

it('preserves the archived status when editing an archived announcement', function () {
    $admin = makeSuperAdmin();
    $announcement = Announcement::factory()->create([
        'status' => 'archived',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.announcements.edit', $announcement))
        ->assertOk()
        ->assertSee('value="archived" selected', false);

    $this->put(route('admin.announcements.update', $announcement), announcementManagementPayload([
        'status' => 'archived',
    ]))->assertRedirect(route('admin.announcements.index'));

    expect($announcement->fresh()->status)->toBe('archived');
});

it('restricts class announcements to the manager study program', function () {
    $admin = makeAdminProdi(studyProgram(), 'announcement-admin@trunojoyo.ac.id');
    $otherOffering = classSessionOfferingFixture('active', otherProgram());
    $outsideAnnouncement = Announcement::factory()->create([
        'scope' => 'course',
        'course_offering_id' => $otherOffering->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.announcements.edit', $outsideAnnouncement))
        ->assertNotFound();

    $this->post(route('admin.announcements.store'), announcementManagementPayload([
        'scope' => 'course',
        'course_offering_id' => $otherOffering->id,
    ]))->assertSessionHasErrors('course_offering_id');
});

it('shows class announcements only to enrolled students', function () {
    $creator = makeSuperAdmin();
    $offering = classSessionOfferingFixture();
    $announcement = Announcement::factory()->create([
        'scope' => 'course',
        'course_offering_id' => $offering->id,
        'status' => 'published',
        'published_at' => now()->subMinute(),
        'created_by' => $creator->id,
    ]);
    $enrolledUser = makeStudentUser('231422100301');
    $enrolledUser->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $enrolledUser->student->id,
        'status' => 'active',
    ]);
    $otherStudent = makeStudentUser('231422100302');
    $otherStudent->assignRole('mahasiswa');
    $file = UploadedFile::fake()->createWithContent(
        'jadwal.pdf',
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
    );
    $media = app(MediaStorage::class)->store($file, 'announcement', $creator);
    AnnouncementAttachment::query()->create([
        'announcement_id' => $announcement->id,
        'media_file_id' => $media->id,
        'created_at' => now(),
    ]);
    $signedUrl = 'https://storage.example.test/private/'.$media->path;
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => $signedUrl);

    $this->actingAs($enrolledUser)
        ->get(route('announcements.index'))
        ->assertOk()
        ->assertSee($announcement->title);
    $this->actingAs($enrolledUser)
        ->get(route('media.download', $media))
        ->assertRedirect($signedUrl);

    $this->actingAs($otherStudent)
        ->get(route('announcements.index'))
        ->assertOk()
        ->assertDontSee($announcement->title);
    $this->actingAs($otherStudent)
        ->get(route('media.download', $media))
        ->assertForbidden();
});

it('denies announcement management to roles without the permission', function () {
    $student = makeStudentUser('231422100303');
    $student->assignRole('mahasiswa');
    $lecturer = makeLecturerUser('0712345603');
    $lecturer->assignRole('dosen');

    foreach ([$student, $lecturer] as $user) {
        $this->actingAs($user)
            ->get(route('admin.announcements.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.announcements.store'), announcementManagementPayload())
            ->assertForbidden();
    }
});

it('allows kaprodi to access announcement and event management pages', function () {
    $kaprodi = User::factory()->create(['email' => 'kaprodi-informasi@trunojoyo.ac.id']);
    $kaprodi->assignRole('kaprodi');

    $this->actingAs($kaprodi)->get(route('admin.announcements.index'))->assertOk();
    $this->actingAs($kaprodi)->get(route('admin.events.index'))->assertOk();
});
