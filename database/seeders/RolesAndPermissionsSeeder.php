<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Permission awal. Tambah di sini saat modul baru dikerjakan. */
    private const PERMISSIONS = [
        'manage users',
        'manage study programs',
        'manage academic data',
        'manage announcements',
        'manage events',
        'view academic reports',
    ];

    /** @var array<string, array<int, string>> */
    private const ROLES = [
        'super_admin' => self::PERMISSIONS,
        'admin_prodi' => ['manage users', 'manage academic data', 'manage announcements', 'manage events', 'view academic reports'],
        'kaprodi' => ['manage announcements', 'manage events', 'view academic reports'],
        'dosen' => [],
        'mahasiswa' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::ROLES as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }
    }
}
