<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\LearningMaterial;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\Semester;
use App\Models\User;
use App\Services\Storage\MediaStorage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
});

function studentMaterialOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = Semester::query()->where('is_active', true)->first();
    if (! $semester) {
        $year = academicYearFixture(['name' => '2025/2026 Student Materials '.$sequence]);
        $semester = semesterFixture($year, ['is_active' => true]);
    }
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'ST'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
        'name' => 'Materi Mahasiswa '.$sequence,
        'credits' => 3,
    ]);

    return CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);
}

function studentMaterialLecturer(CourseOffering $offering): User
{
    static $sequence = 0;
    $sequence++;
    $lecturer = makeLecturerUser('0799'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT));
    $lecturer->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $lecturer->lecturer->id,
        'teaching_role' => 'lecturer',
    ]);

    return $lecturer;
}

function studentMaterialSection(CourseOffering $offering, string $title, int $position, bool $published): CourseSection
{
    return CourseSection::create([
        'course_offering_id' => $offering->id,
        'title' => $title,
        'position' => $position,
        'is_published' => $published,
    ]);
}

function studentMaterialRecord(
    CourseSection $section,
    User $actor,
    string $title,
    string $type = 'text',
    ?string $content = 'Isi materi',
    string $status = 'published',
    ?string $publishedAt = null,
): LearningMaterial {
    return LearningMaterial::create([
        'course_section_id' => $section->id,
        'title' => $title,
        'content' => $content,
        'material_type' => $type,
        'status' => $status,
        'published_at' => $status === 'published' ? ($publishedAt ?? now()) : null,
        'created_by' => $actor->id,
    ]);
}

function studentMaterialEnroll(User $student, CourseOffering $offering, string $status = 'active'): Enrollment
{
    $student->assignRole('mahasiswa');

    return Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => $status,
    ]);
}

function studentMaterialUpload(LearningMaterial $material, User $uploader, string $name = 'handout.pdf'): MediaFile
{
    $upload = UploadedFile::fake()->createWithContent(
        $name,
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF",
    );
    $media = app(MediaStorage::class)->store($upload, 'material', $uploader);

    DB::table('material_attachments')->insert([
        'id' => (string) Str::uuid(),
        'learning_material_id' => $material->id,
        'media_file_id' => $media->id,
        'created_at' => now(),
    ]);

    return $media;
}

it('shows students only published sections and materials in the required order on web and api', function () {
    $offering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $first = studentMaterialSection($offering, 'Bagian Pertama', 1, true);
    $second = studentMaterialSection($offering, 'Bagian Kedua', 2, true);
    $hidden = studentMaterialSection($offering, 'Bagian Tersembunyi', 0, false);
    studentMaterialRecord($first, $lecturer, 'Terbit Lebih Akhir', publishedAt: '2025-02-02 00:00:00');
    studentMaterialRecord($first, $lecturer, 'Terbit Lebih Awal', publishedAt: '2025-02-01 00:00:00');
    studentMaterialRecord($first, $lecturer, 'Draf Rahasia', status: 'draft');
    studentMaterialRecord($first, $lecturer, 'Arsip Rahasia', status: 'archived');
    studentMaterialRecord($second, $lecturer, 'Materi Bagian Kedua', publishedAt: '2025-02-03 00:00:00');
    studentMaterialRecord($hidden, $lecturer, 'Materi Bagian Tersembunyi');

    $student = makeStudentUser('231411100701');
    studentMaterialEnroll($student, $offering);

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Bagian Pertama')
        ->assertSee('Terbit Lebih Awal')
        ->assertDontSee('Bagian Tersembunyi')
        ->assertDontSee('Draf Rahasia')
        ->assertDontSee('Arsip Rahasia');

    $sections = asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sections")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Bagian Pertama')
        ->assertJsonPath('data.0.materials.0.title', 'Terbit Lebih Awal')
        ->assertJsonPath('data.0.materials.1.title', 'Terbit Lebih Akhir');

    expect($sections->json('data'))->not->toContain(['title' => 'Bagian Tersembunyi']);

    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.title', 'Terbit Lebih Awal')
        ->assertJsonPath('data.1.title', 'Terbit Lebih Akhir')
        ->assertJsonPath('data.2.title', 'Materi Bagian Kedua');
});

it('embeds supported YouTube URLs and presents other video links as external links', function () {
    $offering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $section = studentMaterialSection($offering, 'Video', 1, true);
    studentMaterialRecord($section, $lecturer, 'YouTube Watch', 'video_link', 'https://www.youtube.com/watch?v=abcdefghijk');
    studentMaterialRecord($section, $lecturer, 'YouTube Short', 'video_link', 'https://youtu.be/zyxwvutsrqp');
    studentMaterialRecord($section, $lecturer, 'Vimeo', 'video_link', 'https://vimeo.com/123456');
    studentMaterialRecord($section, $lecturer, 'Tautan Eksternal', 'external_link', 'https://example.test/kelas');
    studentMaterialRecord($section, $lecturer, 'ID Tidak Valid', 'video_link', 'https://youtu.be/short');

    $student = makeStudentUser('231411100702');
    studentMaterialEnroll($student, $offering);

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('https://www.youtube-nocookie.com/embed/abcdefghijk')
        ->assertSee('https://www.youtube-nocookie.com/embed/zyxwvutsrqp')
        ->assertSee('allowfullscreen')
        ->assertSee('referrerpolicy="strict-origin-when-cross-origin"', false)
        ->assertSee('https://vimeo.com/123456')
        ->assertSee('https://example.test/kelas')
        ->assertSee('Buka di Tab Baru')
        ->assertDontSee('youtube-nocookie.com/embed/short');
});

it('allows authorized attachment downloads and rejects unpublished or inactive class material', function () {
    Storage::fake('supabase');
    $offering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $section = studentMaterialSection($offering, 'Berkas', 1, true);
    $material = studentMaterialRecord($section, $lecturer, 'Handout', 'file', null);
    $media = studentMaterialUpload($material, $lecturer);
    $student = makeStudentUser('231411100703');
    studentMaterialEnroll($student, $offering);
    Storage::disk('supabase')->buildTemporaryUrlsUsing(fn () => 'https://storage.example.test/signed');

    $this->actingAs($student)->get(route('media.download', $media))
        ->assertRedirect('https://storage.example.test/signed');

    $page = $this->actingAs($student)->get("/kelas-saya/{$offering->id}")->assertOk();
    $page->assertSee($media->original_name)
        ->assertSee(route('media.download', $media))
        ->assertSee('KB');

    $api = asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials")
        ->assertOk();
    expect($api->json('data.0.attachments.0.download_url'))->toBe(route('media.download', $media))
        ->and($api->json('data.0.attachments.0'))->not->toHaveKey('path');

    $material->update(['status' => 'draft']);
    $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();
    $material->update(['status' => 'published']);
    $section->update(['is_published' => false]);
    $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();
    $section->update(['is_published' => true]);

    foreach (['draft', 'completed', 'cancelled'] as $status) {
        $offering->update(['status' => $status]);
        $this->actingAs($student)->get("/kelas-saya/{$offering->id}")->assertForbidden();
        asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sections")->assertForbidden();
        asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials")->assertForbidden();
        $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();
    }
});

it('denies dropped and completed students access to class materials and downloads', function () {
    Storage::fake('supabase');
    $offering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $section = studentMaterialSection($offering, 'Materi', 1, true);
    $material = studentMaterialRecord($section, $lecturer, 'Materi Terbit');
    $media = studentMaterialUpload($material, $lecturer);
    $student = makeStudentUser('231411100704');
    $enrollment = studentMaterialEnroll($student, $offering, 'dropped');

    foreach (['dropped', 'completed'] as $status) {
        $enrollment->update(['status' => $status]);
        $this->actingAs($student)->get("/kelas-saya/{$offering->id}")->assertForbidden();
        asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sections")->assertForbidden();
        asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials/{$material->id}")->assertForbidden();
        $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();
    }
});

it('denies students enrolled in another class access to class materials and downloads', function () {
    Storage::fake('supabase');
    $offering = studentMaterialOffering();
    $otherOffering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $section = studentMaterialSection($offering, 'Materi', 1, true);
    $material = studentMaterialRecord($section, $lecturer, 'Materi Terbit');
    $media = studentMaterialUpload($material, $lecturer);
    $student = makeStudentUser('231411100705');
    studentMaterialEnroll($student, $otherOffering);

    $this->actingAs($student)->get("/kelas-saya/{$offering->id}")->assertForbidden();
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sections")->assertForbidden();
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials/{$material->id}")->assertForbidden();
    $this->actingAs($student)->get(route('media.download', $media))->assertForbidden();
});

it('supports lecturer-only student preview without changing normal content management', function () {
    $offering = studentMaterialOffering();
    $lecturer = studentMaterialLecturer($offering);
    $published = studentMaterialSection($offering, 'Bagian Terbit', 1, true);
    $hidden = studentMaterialSection($offering, 'Bagian Draf', 2, false);
    studentMaterialRecord($published, $lecturer, 'Materi Terbit');
    studentMaterialRecord($published, $lecturer, 'Materi Draf', status: 'draft');
    studentMaterialRecord($published, $lecturer, 'Materi Arsip', status: 'archived');
    studentMaterialRecord($hidden, $lecturer, 'Materi Bagian Draf');

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Pratinjau sebagai Mahasiswa')
        ->assertSee('Tambah Bagian Kelas')
        ->assertSee('Materi Draf');

    $this->actingAs($lecturer)->get("/kelas-saya/{$offering->id}?preview=student")
        ->assertOk()
        ->assertSee('Anda sedang melihat kelas dalam mode Pratinjau Mahasiswa')
        ->assertSee('Keluar dari Pratinjau')
        ->assertSee('Materi Terbit')
        ->assertDontSee('Bagian Draf')
        ->assertDontSee('Materi Draf')
        ->assertDontSee('Materi Arsip')
        ->assertDontSee('Tambah Bagian Kelas')
        ->assertDontSee('Urutkan bagian')
        ->assertDontSee('Tambah materi ke bagian ini')
        ->assertDontSee('Edit materi / tambah lampiran')
        ->assertDontSee('Terbitkan')
        ->assertDontSee('Mahasiswa Terdaftar');

    $student = makeStudentUser('231411100707');
    studentMaterialEnroll($student, $offering);
    $this->actingAs($student)->get("/kelas-saya/{$offering->id}?preview=student")
        ->assertOk()
        ->assertDontSee('Anda sedang melihat kelas dalam mode Pratinjau Mahasiswa')
        ->assertDontSee('Keluar dari Pratinjau')
        ->assertSee('Materi Terbit')
        ->assertDontSee('Materi Draf');

    $this->actingAs($lecturer)->get('/kelas-saya?semester=all')
        ->assertOk()
        ->assertSee('1 bagian terbit · 1 materi terbit');
});
