<?php

namespace App\Enums;

use App\Models\User;

enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case AdminProdi = 'admin_prodi';
    case Kaprodi = 'kaprodi';
    case Dosen = 'dosen';
    case Mahasiswa = 'mahasiswa';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }

    /** Role yang boleh diberikan oleh $actor: Super Admin semua, Admin Prodi hanya dosen & mahasiswa. */
    public static function assignableBy(User $actor): array
    {
        return $actor->hasRole(self::SuperAdmin->value)
            ? self::values()
            : [self::Dosen->value, self::Mahasiswa->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::AdminProdi => 'Admin Prodi',
            self::Kaprodi => 'Kaprodi',
            self::Dosen => 'Dosen',
            self::Mahasiswa => 'Mahasiswa',
        };
    }
}
