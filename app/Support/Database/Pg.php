<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Helper migration LMS: konvensi UUID, FK + indeks, dan CHECK constraint.
 * Perintah khusus PostgreSQL otomatis dilewati di SQLite (dipakai tes), sehingga
 * migration tetap bisa dijalankan di dua driver tersebut.
 */
final class Pg
{
    public static function isPgsql(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    /** Primary key UUID. Di PostgreSQL ditambah default gen_random_uuid() untuk insert mentah/seeder. */
    public static function uuidPk(Blueprint $table, string $column = 'id'): void
    {
        $col = $table->uuid($column)->primary();

        if (self::isPgsql()) {
            $col->default(DB::raw('gen_random_uuid()'));
        }
    }

    /**
     * Foreign key UUID + indeks (aturan Addendum §6: setiap FK diindeks).
     * Set $index=false bila kolom sudah menjadi kolom pertama pada unique/composite index.
     */
    public static function fk(
        Blueprint $table,
        string $column,
        string $references,
        string $onDelete = 'restrict',
        bool $nullable = false,
        bool $index = true,
        bool $unique = false,
    ): void {
        $col = $table->foreignUuid($column);

        if ($nullable) {
            $col->nullable();
        }

        $col->constrained($references)->onDelete($onDelete);

        if ($unique) {
            $table->unique($column);
        } elseif ($index) {
            $table->index($column);
        }
    }

    /** CHECK constraint (hanya PostgreSQL). Nama: {table}_{name}_check. */
    public static function check(string $table, string $name, string $expression): void
    {
        if (! self::isPgsql()) {
            return;
        }

        DB::statement("ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$table}_{$name}_check\" CHECK ({$expression})");
    }

    /** CHECK "kolom IN (...)" pengganti ENUM. NULL tetap lolos (kolom nullable). */
    public static function in(string $table, string $column, array $values): void
    {
        $list = implode(', ', array_map(fn (string $v) => "'".str_replace("'", "''", $v)."'", $values));

        self::check($table, $column, "\"{$column}\" IN ({$list})");
    }

    /** Aktifkan RLS tanpa policy (Addendum §7). Panggil di migration tabel baru. */
    public static function enableRls(string $table): void
    {
        if (self::isPgsql()) {
            DB::statement("ALTER TABLE \"{$table}\" ENABLE ROW LEVEL SECURITY");
        }
    }
}
