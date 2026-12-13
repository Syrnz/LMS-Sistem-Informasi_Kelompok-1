<?php

use App\Helpers\MenuHelper;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/Hub/HubTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['sanctum.stateful' => ['localhost:8000'], 'lms.allowed_email_domains' => []]);
    $this->withoutVite();
});

/** @return array<int, array<string, mixed>> */
function navFlattenGroups(array $groups): array
{
    $entries = [];
    foreach ($groups as $group) {
        foreach ($group['items'] as $item) {
            if (isset($item['subItems'])) {
                foreach ($item['subItems'] as $sub) {
                    $entries[] = $sub;
                }

                continue;
            }

            $entries[] = $item;
        }
    }

    return $entries;
}

/** Path yang tampil bagi $user, memakai filter sidebar yang sama (MenuHelper::getMenuGroups). */
function navVisiblePaths(User $user): array
{
    Auth::forgetGuards();
    test()->actingAs($user, 'web');

    return array_values(array_map(
        fn (array $entry): string => $entry['path'],
        navFlattenGroups(MenuHelper::getMenuGroups()),
    ));
}

/** @return array<int, string> */
function navAllPaths(): array
{
    return array_values(array_map(
        fn (array $entry): string => $entry['path'],
        navFlattenGroups(config('navigation.groups')),
    ));
}

it('tidak ada item sidebar yang 404 atau 5xx untuk peran mana pun', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);

    $roles = [
        'super_admin' => fn (): User => rptUser('super_admin'),
        'admin_prodi' => fn (): User => rptUser('admin_prodi', $si),
        'kaprodi' => fn (): User => rptUser('kaprodi', $si),
        'dosen' => fn (): User => hubLecturer('Dosen Nav', $si),
        'mahasiswa' => fn (): User => hubStudent('231000000031', $si),
    ];
    $checked = 0;

    foreach ($roles as $role => $make) {
        $user = $make();
        $paths = navVisiblePaths($user);
        expect($paths)->not->toBeEmpty("Menu {$role} kosong");

        foreach ($paths as $path) {
            $status = rptWeb($user, $path)->getStatusCode();
            expect($status)->toBeIn([200, 301, 302], "{$role} membuka {$path} mendapat {$status}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(20);
});

it('menyorot tepat satu item induk untuk sub-halaman', function () {
    $paths = navAllPaths();
    $cases = [
        ['/laporan/kelas', '/laporan'],
        ['/kelas-saya/0192abcd-0000-7000-8000-000000000000/tugas/xyz', '/kelas-saya'],
        ['/kelas-saya/0192abcd-0000-7000-8000-000000000000', '/kelas-saya'],
        ['/presensi', '/presensi'],
        ['/diskusi', '/diskusi'],
        ['/admin/pengguna/impor', '/admin/pengguna/impor'],
        ['/admin/mahasiswa', '/admin/mahasiswa'],
        ['/dashboard', '/dashboard'],
    ];

    foreach ($cases as [$current, $expected]) {
        $matches = array_values(array_filter(
            $paths,
            fn (string $path): bool => MenuHelper::matchesPath($path, $current, $paths),
        ));

        expect($matches)->toBe([$expected], "Penyorotan untuk {$current}");
    }

    expect(MenuHelper::matchesPath('/kelas-saya', '/kelas-saya-lain', $paths))->toBeFalse()
        ->and(MenuHelper::matchesPath('/laporan', '/laporan-lain/kelas', $paths))->toBeFalse()
        ->and(MenuHelper::matchesPath('/presensi', '/presensi/2026', $paths))->toBeTrue();
});

it('memilih induk terdekat ketika dua path berpotensi cocok', function () {
    $paths = ['/laporan', '/laporan/kelas'];

    expect(MenuHelper::matchesPath('/laporan', '/laporan/kelas', $paths))->toBeFalse()
        ->and(MenuHelper::matchesPath('/laporan/kelas', '/laporan/kelas', $paths))->toBeTrue();
});

it('menyorot item aktif di HTML sidebar hanya satu untuk halaman laporan', function () {
    $si = rptProgram('SI');
    rptSemester(['is_active' => true]);
    $actor = rptUser('super_admin');
    rptOffering(Semester::query()->where('is_active', true)->first(), $si);

    $html = rptWeb($actor, '/laporan/kelas')->assertOk()->getContent();

    expect(substr_count($html, 'data-menu-active="true"'))->toBe(1);
});

it('tidak memiliki nama route ganda dan semua route baru menunjuk method yang ada', function () {
    $names = [];
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if ($route->getName() !== null) {
            $names[$route->getName()][] = $route->uri();
        }

        if (in_array($route->uri(), ['profil', 'profile', 'presensi', 'diskusi'], true)) {
            $checked++;
            $action = $route->getActionName();

            if ($action === 'Closure') {
                continue;
            }

            [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
            expect(class_exists($class))->toBeTrue("Kelas {$class} tidak ada")
                ->and(method_exists($class, $method))->toBeTrue("{$class}@{$method} tidak ada");
        }
    }

    expect(array_filter($names, fn (array $uris): bool => count($uris) > 1))->toBe([])
        ->and($checked)->toBeGreaterThanOrEqual(4);
});
