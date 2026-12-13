<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

require_once __DIR__.'/ReportTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

it('mengizinkan peran pimpinan prodi pada semua laporan web dan API', function () {
    $si = rptProgram('SI');
    rptOffering(rptSemester(['is_active' => true]), $si);
    $actors = [
        'super admin' => rptUser('super_admin'),
        'kaprodi' => rptUser('kaprodi', $si),
        'admin prodi' => rptUser('admin_prodi', $si),
    ];

    foreach ($actors as $label => $actor) {
        foreach (rptWebPaths() as $path) {
            rptWeb($actor, $path)->assertOk();
        }
        foreach (rptApiPaths() as $path) {
            rptApi($actor, $path)->assertOk()->assertJsonStructure(['data', 'meta']);
        }
    }
});

it('menolak filter prodi di luar cakupan dengan 403 dan bukan mengabaikannya', function () {
    $si = rptProgram('SI');
    $ti = rptProgram('TI');
    rptOffering(rptSemester(['is_active' => true]), $ti);

    foreach (['kaprodi', 'admin_prodi'] as $role) {
        $actor = rptUser($role, $si);

        foreach (rptWebPaths() as $path) {
            rptWeb($actor, rptWithQuery($path, ['study_program_id' => $ti->id]))->assertForbidden();
        }
        foreach (rptApiPaths() as $path) {
            rptApi($actor, rptWithQuery($path, ['study_program_id' => $ti->id]))->assertForbidden();
        }
        foreach (rptExportTypes() as $type) {
            rptApi($actor, rptWithQuery("/api/v1/reports/{$type}/export", ['study_program_id' => $ti->id]))->assertForbidden();
            rptWeb($actor, rptWithQuery("/laporan/{$type}/export", ['study_program_id' => $ti->id]))->assertForbidden();
        }

        rptWeb($actor, rptWithQuery('/laporan', ['study_program_id' => $si->id]))->assertOk();
    }
});

it('menolak dosen, mahasiswa, dan akun tanpa permission pada semua laporan', function () {
    $si = rptProgram('SI');
    rptOffering(rptSemester(['is_active' => true]), $si);
    $denied = [
        'dosen' => rptUser('dosen', $si),
        'mahasiswa' => rptUser('mahasiswa', $si),
        'tanpa peran' => rptUser(''),
        'kaprodi tanpa cakupan' => rptUser('kaprodi'),
    ];

    foreach ($denied as $label => $actor) {
        foreach (rptWebPaths() as $path) {
            rptWeb($actor, $path)->assertForbidden();
        }
        foreach (rptApiPaths() as $path) {
            rptApi($actor, $path)->assertForbidden();
        }
        foreach (rptExportTypes() as $type) {
            rptApi($actor, "/api/v1/reports/{$type}/export")->assertForbidden();
            rptWeb($actor, "/laporan/{$type}/export")->assertForbidden();
        }
    }
});

it('mengalihkan tamu ke login pada web dan 401 pada API', function () {
    foreach (rptWebPaths() as $path) {
        Auth::forgetGuards();
        $this->get($path)->assertRedirect(route('login'));
    }
    foreach (rptApiPaths() as $path) {
        Auth::forgetGuards();
        $this->getJson($path, statefulHeaders())->assertUnauthorized();
    }
    foreach (rptExportTypes() as $type) {
        Auth::forgetGuards();
        $this->getJson("/api/v1/reports/{$type}/export", statefulHeaders())->assertUnauthorized();
    }
});

it('menolak jenis ekspor yang tidak dikenal dengan 404', function () {
    $actor = rptUser('super_admin');

    rptApi($actor, '/api/v1/reports/rahasia/export')->assertNotFound();
});

it('memvalidasi filter dengan 422 untuk semester atau prodi yang tidak ada bagi super admin', function () {
    $actor = rptUser('super_admin');

    rptApi($actor, rptWithQuery('/api/v1/reports/summary', ['semester_id' => '00000000-0000-0000-0000-000000000000']))
        ->assertUnprocessable()->assertJsonValidationErrors('semester_id');
});

it('menampilkan menu Laporan hanya bagi yang berhak', function () {
    $si = rptProgram('SI');
    rptOffering(rptSemester(['is_active' => true]), $si);

    foreach (['super_admin' => null, 'kaprodi' => $si, 'admin_prodi' => $si] as $role => $program) {
        rptWeb(rptUser($role, $program), '/dashboard')->assertOk()->assertSee('href="/laporan"', false);
    }
    foreach (['dosen', 'mahasiswa'] as $role) {
        rptWeb(rptUser($role, $si), '/dashboard')->assertOk()->assertDontSee('href="/laporan"', false);
    }
});

it('merender setiap halaman laporan untuk peran berhak tanpa variabel hilang', function () {
    $data = rptAccuracyData();

    foreach (['super_admin' => null, 'kaprodi' => $data['si'], 'admin_prodi' => $data['si']] as $role => $program) {
        $actor = rptUser($role, $program);
        foreach (rptWebPaths() as $path) {
            rptWeb($actor, $path)->assertOk()->assertDontSee('Undefined variable');
        }
    }

    rptWeb(rptUser('super_admin'), '/laporan/kelas?q=Algoritma')->assertOk()->assertSee('Algoritma');
    rptWeb(rptUser('super_admin'), '/laporan')->assertOk()->assertSee('A');
});
