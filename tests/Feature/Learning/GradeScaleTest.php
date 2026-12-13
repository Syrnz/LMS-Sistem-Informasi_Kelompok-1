<?php

use App\Models\GradeScaleEntry;
use App\Services\Learning\GradeScaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000']]);
    $this->withoutVite();
});

function gradeScalePayload(array $overrides = []): array
{
    $rows = [
        ['letter' => 'A', 'min_score' => 85, 'grade_point' => 4],
        ['letter' => 'AB', 'min_score' => 78, 'grade_point' => 3.5],
        ['letter' => 'B', 'min_score' => 70, 'grade_point' => 3],
        ['letter' => 'BC', 'min_score' => 62, 'grade_point' => 2.5],
        ['letter' => 'C', 'min_score' => 55, 'grade_point' => 2],
        ['letter' => 'D', 'min_score' => 40, 'grade_point' => 1],
        ['letter' => 'E', 'min_score' => 0, 'grade_point' => 0],
    ];

    foreach ($overrides as $letter => $values) {
        foreach ($rows as $index => $row) {
            if ($row['letter'] === $letter) {
                $rows[$index] = array_merge($row, $values);
            }
        }
    }

    return ['entries' => $rows];
}

it('menyediakan skala sementara bawaan lewat migrasi', function () {
    expect(GradeScaleEntry::count())->toBe(7)
        ->and(GradeScaleEntry::where('letter', 'A')->value('min_score'))->toBe(80.0)
        ->and(GradeScaleEntry::where('letter', 'E')->value('min_score'))->toBe(0.0);
});

it('menentukan huruf berdasarkan batas bawah', function () {
    $service = app(GradeScaleService::class);

    expect($service->resolve(100)->letter)->toBe('A')
        ->and($service->resolve(80)->letter)->toBe('A')
        ->and($service->resolve(79.99)->letter)->toBe('AB')
        ->and($service->resolve(55)->letter)->toBe('C')
        ->and($service->resolve(0)->letter)->toBe('E');
});

it('menolak tamu pada API skala nilai', function () {
    $this->getJson('/api/v1/grade-scale')->assertUnauthorized();
});

it('mengizinkan pengguna login membaca skala nilai', function () {
    $student = makeStudentUser();
    $student->assignRole('mahasiswa');

    asAcademic($student)->getJson('/api/v1/grade-scale')
        ->assertOk()
        ->assertJsonCount(7, 'data')
        ->assertJsonPath('data.0.letter', 'A');
});

it('mengizinkan Super Admin mengubah skala dan memakainya', function () {
    $admin = makeSuperAdmin();

    asAcademic($admin)->putJson('/api/v1/grade-scale', gradeScalePayload())
        ->assertOk()
        ->assertJsonPath('data.0.letter', 'A')
        ->assertJsonPath('data.0.min_score', 85);

    expect(app(GradeScaleService::class)->resolve(80)->letter)->toBe('AB');
    expect(DB::table('audit_logs')->where('action', 'grade_scale.updated')->count())->toBe(1);
});

it('menolak Admin Prodi mengubah skala nilai', function () {
    $admin = makeAdminProdi(studyProgram());

    asAcademic($admin)->putJson('/api/v1/grade-scale', gradeScalePayload())->assertForbidden();

    expect(GradeScaleEntry::where('letter', 'A')->value('min_score'))->toBe(80.0);
});

it('menolak batas bawah yang tidak menurun', function () {
    asAcademic(makeSuperAdmin())
        ->putJson('/api/v1/grade-scale', gradeScalePayload(['AB' => ['min_score' => 90]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entries');
});

it('menolak bobot angka yang naik', function () {
    asAcademic(makeSuperAdmin())
        ->putJson('/api/v1/grade-scale', gradeScalePayload(['BC' => ['grade_point' => 3.8]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entries');
});

it('mewajibkan batas bawah E bernilai 0', function () {
    asAcademic(makeSuperAdmin())
        ->putJson('/api/v1/grade-scale', gradeScalePayload(['E' => ['min_score' => 5]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entries');
});

it('menolak skala yang tidak lengkap', function () {
    $payload = gradeScalePayload();
    array_pop($payload['entries']);

    asAcademic(makeSuperAdmin())->putJson('/api/v1/grade-scale', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('entries');
});

it('menampilkan halaman skala nilai hanya untuk Super Admin', function () {
    $this->actingAs(makeSuperAdmin())->get(route('admin.grade-scale.edit'))
        ->assertOk()
        ->assertSee('Skala nilai huruf');

    $lecturer = makeLecturerUser();
    $lecturer->assignRole('dosen');

    $this->actingAs($lecturer)->get(route('admin.grade-scale.edit'))->assertForbidden();
});

it('menyimpan skala nilai lewat halaman web', function () {
    $this->actingAs(makeSuperAdmin())
        ->put(route('admin.grade-scale.update'), gradeScalePayload())
        ->assertRedirect()
        ->assertSessionHas('status');

    expect(GradeScaleEntry::where('letter', 'B')->value('min_score'))->toBe(70.0)
        ->and(GradeScaleEntry::where('letter', 'A')->value('min_score'))->toBe(85.0);
});
