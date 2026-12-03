<?php

use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\User;
use App\Services\Storage\MediaStorage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('supabase');
});

function validPdfUpload(string $name = 'materi.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
    );
}

function storeTestMedia(User $uploader, string $name = 'materi.pdf'): MediaFile
{
    return app(MediaStorage::class)->store(validPdfUpload($name), 'material', $uploader);
}

function attachMediaToMaterial(MediaFile $media, string $offeringId, User $creator, string $status = 'published', bool $published = true): void
{
    $now = now();
    $sectionId = (string) Str::uuid();
    $materialId = (string) Str::uuid();

    DB::table('course_sections')->insert([
        'id' => $sectionId,
        'course_offering_id' => $offeringId,
        'title' => 'Materi Uji',
        'position' => 1,
        'is_published' => $published,
        'created_at' => $now,
        'updated_at' => $now,
        'deleted_at' => null,
    ]);
    DB::table('learning_materials')->insert([
        'id' => $materialId,
        'course_section_id' => $sectionId,
        'title' => 'Materi Uji',
        'material_type' => 'file',
        'status' => $status,
        'published_at' => $status === 'published' ? $now : null,
        'created_by' => $creator->id,
        'created_at' => $now,
        'updated_at' => $now,
        'deleted_at' => null,
    ]);
    DB::table('material_attachments')->insert([
        'id' => (string) Str::uuid(),
        'learning_material_id' => $materialId,
        'media_file_id' => $media->id,
        'created_at' => $now,
    ]);
}

function attachMediaToAnnouncement(MediaFile $media, User $creator): void
{
    $announcementId = (string) Str::uuid();
    $now = now();

    DB::table('announcements')->insert([
        'id' => $announcementId,
        'title' => 'Pengumuman Uji',
        'content' => 'Isi pengumuman',
        'scope' => 'program',
        'status' => 'draft',
        'is_pinned' => false,
        'created_by' => $creator->id,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('announcement_attachments')->insert([
        'id' => (string) Str::uuid(),
        'announcement_id' => $announcementId,
        'media_file_id' => $media->id,
        'created_at' => $now,
    ]);
}

function activeOfferingFixture(): string
{
    $semester = semesterFixture(academicYearFixture());
    $offeringId = offeringFixture($semester);
    DB::table('course_offerings')->where('id', $offeringId)->update(['status' => 'active']);

    return $offeringId;
}

it('mengunggah berkas dengan nama UUID, checksum, metadata privat, dan audit log', function () {
    $uploader = makeSuperAdmin();
    $file = validPdfUpload('kuliah-minggu-1.pdf');
    $checksum = hash_file('sha256', $file->getRealPath());

    $media = app(MediaStorage::class)->store($file, 'material', $uploader);

    expect($media->original_name)->toBe('kuliah-minggu-1.pdf')
        ->and($media->checksum)->toBe($checksum)
        ->and($media->mime_type)->toBe('application/pdf')
        ->and($media->size_bytes)->toBeInt()
        ->and($media->bucket)->toBe('lms-materials')
        ->and($media->path)->toMatch('/^\d{4}\/\d{2}\/[0-9a-f-]{36}\.pdf$/');

    Storage::disk('supabase')->assertExists($media->path);
    $this->assertDatabaseHas('media_files', [
        'id' => $media->id,
        'uploaded_by' => $uploader->id,
        'original_name' => 'kuliah-minggu-1.pdf',
        'checksum' => $checksum,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'media.uploaded',
        'entity_id' => $media->id,
        'user_id' => $uploader->id,
    ]);
});

it('menolak unggahan yang melampaui ukuran atau memakai MIME palsu', function () {
    $uploader = makeSuperAdmin();
    $oversized = UploadedFile::fake()->create('besar.pdf', 25601, 'application/pdf');
    $script = UploadedFile::fake()->createWithContent('skrip.txt', '<?php echo "bukan PDF";');
    $fakePdf = new UploadedFile($script->getPathname(), 'skrip.pdf', 'application/pdf', null, true);

    expect(fn () => app(MediaStorage::class)->store($oversized, 'material', $uploader))
        ->toThrow(ValidationException::class);
    expect(fn () => app(MediaStorage::class)->store($fakePdf, 'material', $uploader))
        ->toThrow(ValidationException::class);

    expect(MediaFile::count())->toBe(0);
});

it('mengizinkan pemilik mengunduh lewat signed URL dan menolak pengguna tanpa hak akses', function () {
    $owner = makeSuperAdmin();
    $other = makeStudentUser('221411100401');
    $media = storeTestMedia($owner);
    $expectedUrl = 'https://storage.example.test/private/'.$media->path.'?signature=temporary';

    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => $expectedUrl);

    $this->actingAs($owner)->get(route('media.download', $media))->assertRedirect($expectedUrl);
    $this->actingAs($other)->get(route('media.download', $media))->assertForbidden();
});

it('mengizinkan mahasiswa mengunduh materi terbit dari kelas aktif yang diikutinya', function () {
    $owner = makeSuperAdmin();
    $studentUser = makeStudentUser('221411100402');
    $studentUser->assignRole('mahasiswa');
    $offeringId = activeOfferingFixture();
    $media = storeTestMedia($owner);
    attachMediaToMaterial($media, $offeringId, $owner);
    Enrollment::create([
        'course_offering_id' => $offeringId,
        'student_id' => $studentUser->student->id,
        'status' => 'active',
    ]);
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $this->actingAs($studentUser)->get(route('media.download', $media))
        ->assertRedirect('https://storage.example.test/signed');
});

it('membatasi unduhan materi admin prodi pada program studi yang dinaunginya', function () {
    $owner = makeSuperAdmin();
    $offeringId = activeOfferingFixture();
    $media = storeTestMedia($owner);
    attachMediaToMaterial($media, $offeringId, $owner);
    $inScope = makeAdminProdi(studyProgram(), 'admin-si@trunojoyo.ac.id');
    $outOfScope = makeAdminProdi(otherProgram(), 'admin-ti@trunojoyo.ac.id');
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $this->actingAs($inScope)->get(route('media.download', $media))
        ->assertRedirect('https://storage.example.test/signed');
    $this->actingAs($outOfScope)->get(route('media.download', $media))->assertForbidden();
});

it('menolak unduhan oleh mahasiswa dengan enrollment dropped atau section terhapus', function () {
    $owner = makeSuperAdmin();
    $studentUser = makeStudentUser('221411100404');
    $studentUser->assignRole('mahasiswa');
    $offeringId = activeOfferingFixture();
    $media = storeTestMedia($owner);
    attachMediaToMaterial($media, $offeringId, $owner);
    $enrollment = Enrollment::create([
        'course_offering_id' => $offeringId,
        'student_id' => $studentUser->student->id,
        'status' => 'active',
    ]);
    $materialId = DB::table('material_attachments')->where('media_file_id', $media->id)->value('learning_material_id');
    $sectionId = DB::table('learning_materials')->where('id', $materialId)->value('course_section_id');

    $this->actingAs($studentUser)->get(route('media.download', $media))->assertRedirect();
    $enrollment->update(['status' => 'dropped']);
    $this->actingAs($studentUser)->get(route('media.download', $media))->assertForbidden();
    $enrollment->update(['status' => 'active']);
    DB::table('course_sections')->where('id', $sectionId)->update(['deleted_at' => now()]);
    $this->actingAs($studentUser)->get(route('media.download', $media))->assertForbidden();
});

it('menolak mahasiswa mengunduh materi draft dan memberi akses staf kelas yang ditugaskan', function () {
    $owner = makeSuperAdmin();
    $offeringId = activeOfferingFixture();
    $media = storeTestMedia($owner);
    attachMediaToMaterial($media, $offeringId, $owner, status: 'draft');
    $studentUser = makeStudentUser('221411100403');
    $studentUser->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offeringId,
        'student_id' => $studentUser->student->id,
        'status' => 'active',
    ]);
    $lecturerUser = makeLecturerUser('0712345801');
    $lecturerUser->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offeringId,
        'lecturer_id' => $lecturerUser->lecturer->id,
        'teaching_role' => 'assistant',
    ]);
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $this->actingAs($studentUser)->get(route('media.download', $media))->assertForbidden();
    $this->actingAs($lecturerUser)->get(route('media.download', $media))->assertRedirect('https://storage.example.test/signed');
});

it('menghapus hanya berkas yatim yang lebih lama dari batas dan menghormati dry-run', function () {
    $uploader = makeSuperAdmin();
    $oldOrphan = storeTestMedia($uploader, 'old.pdf');
    $recentOrphan = storeTestMedia($uploader, 'recent.pdf');
    $attached = storeTestMedia($uploader, 'attached.pdf');
    attachMediaToAnnouncement($attached, $uploader);

    DB::table('media_files')->whereIn('id', [$oldOrphan->id, $attached->id])
        ->update(['created_at' => now()->subHours(25)]);

    $this->artisan('lms:cleanup-orphan-media', ['--dry-run' => true])
        ->expectsOutput('Berkas yatim ditemukan: 1')
        ->assertExitCode(0);
    $this->assertDatabaseHas('media_files', ['id' => $oldOrphan->id]);
    Storage::disk('supabase')->assertExists($oldOrphan->path);

    $this->artisan('lms:cleanup-orphan-media')
        ->expectsOutput('Berkas yatim dihapus: 1')
        ->assertExitCode(0);

    $this->assertDatabaseMissing('media_files', ['id' => $oldOrphan->id]);
    $this->assertDatabaseHas('media_files', ['id' => $recentOrphan->id]);
    $this->assertDatabaseHas('media_files', ['id' => $attached->id]);
    Storage::disk('supabase')->assertMissing($oldOrphan->path);
    Storage::disk('supabase')->assertExists($recentOrphan->path);
    Storage::disk('supabase')->assertExists($attached->path);
});
