<?php

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Enrollment;
use App\Models\LearningMaterial;
use App\Models\MediaFile;
use App\Models\OfferingLecturer;
use App\Models\User;
use App\Services\Learning\CourseSectionService;
use App\Services\Learning\LearningMaterialService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => ['trunojoyo.ac.id']]);
    $this->withoutVite();
    Storage::fake('supabase');
});

function learningOffering(string $status = 'active'): CourseOffering
{
    static $sequence = 0;
    $sequence++;
    $semester = semesterFixture(academicYearFixture(['name' => '2025/2026 Learning '.$sequence]));
    $course = Course::create([
        'study_program_id' => studyProgram()->id,
        'code' => 'LM'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        'name' => 'Materi Uji '.$sequence,
        'credits' => 3,
    ]);

    $offering = CourseOffering::create([
        'course_id' => $course->id,
        'semester_id' => $semester->id,
        'class_code' => 'A',
        'capacity' => 30,
        'delivery_mode' => 'offline',
        'status' => $status,
    ]);

    return $offering;
}

function assignContentLecturer(CourseOffering $offering, string $role = 'lecturer', string $nidn = '0712345901'): User
{
    $user = makeLecturerUser($nidn);
    $user->assignRole('dosen');
    OfferingLecturer::create([
        'course_offering_id' => $offering->id,
        'lecturer_id' => $user->lecturer->id,
        'teaching_role' => $role,
    ]);

    return $user;
}

function createSectionFor(CourseOffering $offering, User $actor, string $title = 'Minggu 1'): CourseSection
{
    return app(CourseSectionService::class)->create($offering, [
        'title' => $title,
        'is_published' => true,
    ], $actor);
}

function materialPayload(CourseSection $section, string $type = 'text', array $override = []): array
{
    return array_replace([
        'course_section_id' => $section->id,
        'title' => 'Materi Pengantar',
        'material_type' => $type,
        'content' => match ($type) {
            'video_link', 'external_link' => 'https://example.test/materi',
            'file' => null,
            default => 'Konten materi',
        },
    ], $override);
}

function validMaterialPdf(string $name = 'materi.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
}

it('membuat, mengubah, mengurutkan, dan menghapus bagian dengan aman', function () {
    $offering = learningOffering();
    $lecturer = assignContentLecturer($offering, 'coordinator');
    $base = "/api/v1/course-offerings/{$offering->id}/sections";

    $firstResponse = asAcademic($lecturer)->postJson($base, ['title' => 'Bagian awal', 'is_published' => true])
        ->assertCreated()->assertJsonPath('data.position', 1);
    $firstId = $firstResponse->json('data.id');
    $secondResponse = asAcademic($lecturer)->postJson($base, ['title' => 'Bagian berikutnya'])
        ->assertCreated()->assertJsonPath('data.position', 2);
    $secondId = $secondResponse->json('data.id');

    asAcademic($lecturer)->putJson("{$base}/{$secondId}", ['title' => 'Bagian kedua', 'position' => 3])
        ->assertOk()->assertJsonPath('data.title', 'Bagian kedua');
    asAcademic($lecturer)->postJson("{$base}/reorder", ['ordered_ids' => [$secondId, $firstId]])
        ->assertOk()->assertJsonPath('data.0.id', $secondId);
    expect(CourseSection::findOrFail($secondId)->position)->toBe(1)
        ->and(CourseSection::findOrFail($firstId)->position)->toBe(2);
    expect(DB::table('audit_logs')->where('action', 'course_section.reordered')->exists())->toBeTrue();

    $material = app(LearningMaterialService::class)->create(
        $offering,
        materialPayload(CourseSection::findOrFail($secondId)),
        $lecturer,
    );
    asAcademic($lecturer)->deleteJson("{$base}/{$secondId}")
        ->assertUnprocessable()->assertJsonValidationErrors('section');
    $this->assertDatabaseHas('learning_materials', ['id' => $material->id, 'deleted_at' => null]);

    asAcademic($lecturer)->deleteJson("{$base}/{$firstId}")->assertNoContent();
    $this->assertSoftDeleted('course_sections', ['id' => $firstId]);
});

it('creates text and valid URL materials as drafts and publishes with a timestamp', function (string $type) {
    $offering = learningOffering();
    $lecturer = assignContentLecturer($offering, nidn: $type === 'text' ? '0712345902' : '0712345903');
    $section = createSectionFor($offering, $lecturer);
    $path = "/api/v1/course-offerings/{$offering->id}/materials";

    $response = asAcademic($lecturer)->postJson($path, materialPayload($section, $type))
        ->assertCreated()
        ->assertJsonPath('data.material_type', $type)
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.published_at', null);
    $materialId = $response->json('data.id');

    asAcademic($lecturer)->postJson("{$path}/{$materialId}/publish")
        ->assertOk()->assertJsonPath('data.status', 'published');
    expect(LearningMaterial::findOrFail($materialId)->published_at)->not->toBeNull();
    asAcademic($lecturer)->postJson("{$path}/{$materialId}/unpublish")
        ->assertOk()->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.published_at', null);
    asAcademic($lecturer)->postJson("{$path}/{$materialId}/archive")
        ->assertOk()->assertJsonPath('data.status', 'archived');
})->with([
    'text' => 'text',
    'video' => 'video_link',
    'external' => 'external_link',
]);

it('validates material URLs and enforces the file attachment count', function () {
    $offering = learningOffering();
    $lecturer = assignContentLecturer($offering, nidn: '0712345904');
    $section = createSectionFor($offering, $lecturer);
    $path = "/api/v1/course-offerings/{$offering->id}/materials";

    asAcademic($lecturer)->postJson($path, materialPayload($section, 'video_link', ['content' => 'not a URL']))
        ->assertUnprocessable()->assertJsonValidationErrors('content');
    asAcademic($lecturer)->postJson($path, materialPayload($section, 'file'))
        ->assertUnprocessable()->assertJsonValidationErrors('attachments');
    asAcademic($lecturer)->postJson($path, [
        ...materialPayload($section, 'file'),
        'attachments' => array_map(fn ($number) => validMaterialPdf("{$number}.pdf"), range(1, 6)),
    ])->assertUnprocessable()->assertJsonValidationErrors('attachments');

    expect(LearningMaterial::count())->toBe(0)
        ->and(MediaFile::count())->toBe(0);
});

it('stores, updates, publishes, and removes file attachments only through private media resources', function () {
    $offering = learningOffering();
    $lecturer = assignContentLecturer($offering, nidn: '0712345905');
    $section = createSectionFor($offering, $lecturer);
    $path = "/api/v1/course-offerings/{$offering->id}/materials";

    $created = asAcademic($lecturer)->postJson($path, [
        ...materialPayload($section, 'file'),
        'attachments' => [validMaterialPdf('handout.pdf')],
    ])->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.attachments.0.original_name', 'handout.pdf');
    $materialId = $created->json('data.id');
    $mediaId = $created->json('data.attachments.0.id');
    $media = MediaFile::findOrFail($mediaId);

    Storage::disk('supabase')->assertExists($media->path);
    expect($created->json('data.attachments.0.download_url'))->toContain("/media/{$mediaId}")
        ->and($created->json('data.attachments.0.path'))->toBeNull();

    asAcademic($lecturer)->putJson("{$path}/{$materialId}", [
        ...materialPayload($section, 'file', ['keep_attachment_ids' => [$mediaId]]),
        'attachments' => [validMaterialPdf('slides.pdf')],
    ])->assertOk()->assertJsonCount(2, 'data.attachments');

    asAcademic($lecturer)->postJson("{$path}/{$materialId}/publish")->assertOk();
    asAcademic($lecturer)->deleteJson("{$path}/{$materialId}/attachments/{$mediaId}")->assertNoContent();
    expect(DB::table('material_attachments')->where('media_file_id', $mediaId)->exists())->toBeFalse()
        ->and(MediaFile::find($mediaId))->toBeNull();

    $remainingId = LearningMaterial::findOrFail($materialId)->attachments()->value('media_file_id');
    asAcademic($lecturer)->deleteJson("{$path}/{$materialId}/attachments/{$remainingId}")
        ->assertUnprocessable()->assertJsonValidationErrors('media_file');
});

it('allows an assigned lecturer to update class content', function () {
    $offering = learningOffering();
    $coordinator = assignContentLecturer($offering, 'coordinator', '0712345906');
    $lecturer = assignContentLecturer($offering, 'lecturer', '0712345907');
    $section = createSectionFor($offering, $coordinator);
    $material = app(LearningMaterialService::class)->create(
        $offering,
        materialPayload($section),
        $coordinator,
    );
    $path = "/api/v1/course-offerings/{$offering->id}/materials/{$material->id}";

    asAcademic($lecturer)->putJson($path, materialPayload($section, 'text', ['title' => 'Diperbarui']))
        ->assertOk()->assertJsonPath('data.title', 'Diperbarui');
});

it('denies an assistant from editing class content', function () {
    $offering = learningOffering();
    $assistant = assignContentLecturer($offering, 'assistant', '0712345908');
    $section = createSectionFor($offering, $assistant);
    $material = app(LearningMaterialService::class)->create(
        $offering,
        materialPayload($section),
        $assistant,
    );
    $this->actingAs($assistant)->get("/kelas-saya/{$offering->id}")
        ->assertOk()->assertSee('Anda terdaftar sebagai asisten')->assertDontSee('Tambah Bagian Kelas');
    asAcademic($assistant)->getJson("/api/v1/course-offerings/{$offering->id}/materials")
        ->assertOk()->assertJsonCount(0, 'data');

    asAcademic($assistant)->putJson(
        "/api/v1/course-offerings/{$offering->id}/materials/{$material->id}",
        materialPayload($section, 'text', ['title' => 'Tidak boleh']),
    )->assertForbidden();
    asAcademic($assistant)->deleteJson("/api/v1/course-offerings/{$offering->id}/materials/{$material->id}")
        ->assertForbidden();
});

it('denies a lecturer assigned to a different class from managing this class content', function () {
    $offering = learningOffering();
    $otherOffering = learningOffering();
    $otherLecturer = assignContentLecturer($otherOffering, 'lecturer', '0712345909');

    asAcademic($otherLecturer)->postJson("/api/v1/course-offerings/{$offering->id}/sections", ['title' => 'Tidak boleh'])
        ->assertForbidden();
});

it('denies a student from deleting a class material', function () {
    $offering = learningOffering();
    $coordinator = assignContentLecturer($offering, 'coordinator', '0712345911');
    $student = makeStudentUser('221411100502');
    $student->assignRole('mahasiswa');
    $section = createSectionFor($offering, $coordinator);
    $material = app(LearningMaterialService::class)->create(
        $offering,
        materialPayload($section),
        $coordinator,
    );

    asAcademic($student)->deleteJson("/api/v1/course-offerings/{$offering->id}/materials/{$material->id}")
        ->assertForbidden();
});

it('shows only published sections and materials to enrolled students', function () {
    $offering = learningOffering();
    $lecturer = assignContentLecturer($offering, 'lecturer', '0712345912');
    $section = createSectionFor($offering, $lecturer);
    $draft = app(LearningMaterialService::class)->create(
        $offering,
        materialPayload($section, 'text', ['title' => 'Draf rahasia']),
        $lecturer,
    );
    $student = makeStudentUser('221411100503');
    $student->assignRole('mahasiswa');
    Enrollment::create([
        'course_offering_id' => $offering->id,
        'student_id' => $student->student->id,
        'status' => 'active',
    ]);

    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials")
        ->assertOk()->assertJsonCount(0, 'data');
    app(LearningMaterialService::class)->publish($draft, $lecturer);
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/sections")
        ->assertOk()->assertJsonPath('data.0.materials.0.title', 'Draf rahasia');
    asAcademic($student)->getJson("/api/v1/course-offerings/{$offering->id}/materials/{$draft->id}")
        ->assertOk()->assertJsonPath('data.status', 'published');
});

it('menolak seluruh mutasi konten pada kelas selesai atau dibatalkan', function (string $status) {
    $offering = learningOffering();
    $admin = makeSuperAdmin();
    $section = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sections", ['title' => 'Bagian terkunci'])
        ->assertCreated()->json('data.id');
    $material = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/materials", materialPayload(CourseSection::findOrFail($section)))
        ->assertCreated()->json('data.id');
    $offering->update(['status' => $status]);
    $sectionsPath = "/api/v1/course-offerings/{$offering->id}/sections";
    $materialsPath = "/api/v1/course-offerings/{$offering->id}/materials";

    asAcademic($admin)->postJson($sectionsPath, ['title' => 'Tidak boleh'])->assertForbidden();
    asAcademic($admin)->putJson("{$sectionsPath}/{$section}", ['title' => 'Tidak boleh'])->assertForbidden();
    asAcademic($admin)->deleteJson("{$sectionsPath}/{$section}")->assertForbidden();
    asAcademic($admin)->postJson($materialsPath, materialPayload(CourseSection::findOrFail($section)))->assertForbidden();
    asAcademic($admin)->putJson("{$materialsPath}/{$material}", materialPayload(CourseSection::findOrFail($section)))->assertForbidden();
    asAcademic($admin)->deleteJson("{$materialsPath}/{$material}")->assertForbidden();
    asAcademic($admin)->postJson("{$materialsPath}/{$material}/publish")->assertForbidden();
})->with([
    'completed' => 'completed',
    'cancelled' => 'cancelled',
]);

it('membatasi admin prodi ke prodi miliknya dan menampilkan editor web untuk dosen yang berwenang', function () {
    $offering = learningOffering();
    $admin = makeAdminProdi(studyProgram(), 'learning-admin-si@trunojoyo.ac.id');
    $section = asAcademic($admin)->postJson("/api/v1/course-offerings/{$offering->id}/sections", ['title' => 'Bagian prodi'])
        ->assertCreated()->json('data.id');
    $teacher = assignContentLecturer($offering, 'lecturer', '0712345910');

    $this->actingAs($teacher)->get("/kelas-saya/{$offering->id}")
        ->assertOk()
        ->assertSee('Tambah Bagian Kelas')
        ->assertSee('Tambah materi ke bagian ini');
    $this->actingAs($teacher)->post("/kelas-saya/{$offering->id}/bagian", ['title' => 'Bagian via web'])
        ->assertRedirect();
    $webSection = CourseSection::where('course_offering_id', $offering->id)->where('title', 'Bagian via web')->firstOrFail();
    $this->actingAs($teacher)->post("/kelas-saya/{$offering->id}/materi", materialPayload($webSection))
        ->assertRedirect();
    $this->assertDatabaseHas('learning_materials', [
        'course_section_id' => $webSection->id,
        'title' => 'Materi Pengantar',
        'status' => 'draft',
    ]);

    expect(CourseSection::find($section))->not->toBeNull();

    $foreignOffering = learningOffering();
    $foreignProgram = otherProgram();
    $foreignCourse = $foreignOffering->course;
    $foreignCourse->update(['study_program_id' => $foreignProgram->id]);
    asAcademic($admin)->postJson("/api/v1/course-offerings/{$foreignOffering->id}/sections", ['title' => 'Tidak diizinkan'])
        ->assertForbidden();
});
