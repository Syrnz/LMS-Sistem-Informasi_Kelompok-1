<?php

use App\Services\Reports\AcademicReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/ReportTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

/** Isi berkas CSV tanpa BOM, dipecah per baris. */
function rptCsvLines(string $content): array
{
    return array_values(array_filter(explode("\n", str_replace("\r", '', substr($content, 3)))));
}

it('mengekspor CSV dengan BOM, pemisah titik koma, dan nama berkas bertanggal Asia/Jakarta', function () {
    rptAccuracyData();
    $actor = rptUser('super_admin');
    $this->travelTo(Carbon::parse('2026-12-13 20:00:00', 'UTC'));

    foreach (rptExportTypes() as $type) {
        $response = rptApi($actor, "/api/v1/reports/{$type}/export")->assertOk();
        $content = $response->streamedContent();

        expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
            ->and($response->headers->get('content-disposition'))->toContain("laporan-{$type}-20261214.csv")
            ->and(rptCsvLines($content)[0])->toContain(';');
    }

    $web = rptWeb($actor, '/laporan/offerings/export')->assertOk();
    expect($web->streamedContent())->toContain('RPT101');
});

it('menetralkan sel CSV berawalan rumus', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    $offering = rptOffering($semester, $si, ['code' => '=CMD1', 'name' => '+SUM(A1)']);
    rptTeach($offering, rptLecturer('@dosen', $si));
    $actor = rptUser('super_admin');

    $offerings = rptApi($actor, '/api/v1/reports/offerings/export')->streamedContent();
    $workload = rptApi($actor, '/api/v1/reports/lecturer-workload/export')->streamedContent();

    expect($offerings)->toContain("'=CMD1")->toContain("'+SUM(A1)")
        ->and($workload)->toContain("'@dosen")
        ->and($offerings)->not->toContain(';=CMD1')->not->toContain(';+SUM');
});

it('mencatat audit report.exported tanpa isi data', function () {
    $data = rptAccuracyData();
    $actor = rptUser('kaprodi', $data['si']);

    rptApi($actor, rptWithQuery('/api/v1/reports/offerings/export', ['q' => 'Algo', 'study_program_id' => $data['si']->id]))->assertOk()->streamedContent();

    $log = DB::table('audit_logs')->where('action', 'report.exported')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($actor->id)
        ->and($log->module)->toBe('academic');

    $payload = json_decode($log->new_values, true);
    expect($payload['report'])->toBe('offerings')
        ->and($payload['filters']['q'])->toBe('Algo')
        ->and($payload['filters']['study_program_id'])->toBe($data['si']->id);
    expect($log->new_values)->not->toContain('Algoritma')->not->toContain('231000000001')->not->toContain('Andi A');
});

it('tidak mencatat audit untuk ekspor yang ditolak', function () {
    $si = rptProgram('SI');
    $ti = rptProgram('TI');

    rptApi(rptUser('kaprodi', $si), rptWithQuery('/api/v1/reports/offerings/export', ['study_program_id' => $ti->id]))->assertForbidden();
    rptApi(rptUser('dosen', $si), '/api/v1/reports/offerings/export')->assertForbidden();

    expect(DB::table('audit_logs')->where('action', 'report.exported')->count())->toBe(0);
});

it('tidak memuat nilai individu pada CSV mahasiswa berisiko', function () {
    $si = rptProgram('SI');
    $semester = rptSemester(['is_active' => true]);
    $offering = rptOffering($semester, $si);
    $student = rptStudent('231000000301', $si);
    rptEnroll($offering, $student);
    foreach ([1, 2, 3, 4] as $number) {
        rptSession($offering, $number, 'completed');
    }
    rptFinalGrade($offering, $student, 12.34, 'E');

    $content = rptApi(rptUser('super_admin'), '/api/v1/reports/at-risk-students/export')->streamedContent();

    expect($content)->toContain('231000000301')->not->toContain('12,34')->not->toContain('12.34');
});

it('tidak memiliki nama route ganda dan semua route laporan menunjuk method yang ada', function () {
    $names = [];
    $reportRoutes = 0;

    foreach (Route::getRoutes() as $route) {
        $name = $route->getName();
        if ($name !== null) {
            $names[$name][] = $route->uri();
        }

        if (str_starts_with($route->uri(), 'laporan') || str_starts_with($route->uri(), 'api/v1/reports')) {
            $reportRoutes++;
            $action = $route->getActionName();
            [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
            expect(class_exists($class))->toBeTrue("Kelas {$class} tidak ada")
                ->and(method_exists($class, $method))->toBeTrue("{$class}@{$method} tidak ada");
        }
    }

    expect(array_filter($names, fn (array $uris) => count($uris) > 1))->toBe([])
        ->and($reportRoutes)->toBeGreaterThanOrEqual(10);
});

it('tidak memakai alias SELECT di dalam ORDER BY, HAVING, atau WHERE pada kode laporan', function () {
    $files = array_merge(
        glob(app_path('Services/Reports/*.php')) ?: [],
        glob(app_path('Http/Controllers/*/*Report*.php')) ?: [],
        glob(app_path('Http/Controllers/Api/V1/Report*.php')) ?: [],
    );
    expect($files)->not->toBeEmpty();

    $violations = [];
    foreach ($files as $file) {
        $source = file_get_contents($file);
        preg_match_all('/\bAS\s+([a-z_][a-z0-9_]*)\b/i', $source, $aliasMatches);
        $aliases = array_unique(array_map('strtolower', $aliasMatches[1]));

        preg_match_all('/(?:orderByRaw|havingRaw|whereRaw|having|orderBy)\(\s*([\'"])(.*?)\1/s', $source, $clauses, PREG_SET_ORDER);
        foreach ($clauses as $clause) {
            foreach ($aliases as $alias) {
                if (preg_match('/(?<![.\w])'.preg_quote($alias, '/').'(?![\w(])/i', $clause[2])) {
                    $violations[] = basename($file).": {$alias} dipakai di '{$clause[2]}'";
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

it('tidak memakai fungsi khusus satu mesin basis data pada kode laporan', function () {
    $forbidden = ['ILIKE', 'FILTER (WHERE', 'percentile_cont', 'string_agg', 'date_trunc', '->>', 'jsonb', 'group_concat', 'strftime'];
    $files = glob(app_path('Services/Reports/*.php')) ?: [];
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $source = file_get_contents($file);
        foreach ($forbidden as $token) {
            expect(stripos($source, $token))->toBeFalse(basename($file)." memuat {$token}");
        }
    }
});

it('mengompilasi query agregat utama tanpa error', function () {
    $data = rptAccuracyData();
    $service = app(AcademicReportService::class);
    $queries = $service->aggregateQueries(rptUser('super_admin'), $data['semester']->id, null);

    expect($queries)->not->toBeEmpty();
    foreach ($queries as $name => $query) {
        expect($query->toSql())->toBeString()->not->toBeEmpty("Query {$name} kosong");
        expect(fn () => $query->get())->not->toThrow(Throwable::class);
    }
});
