<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hanya satu tahun akademik dan satu semester yang boleh aktif pada satu waktu.
 * Dijaga di database (indeks unik parsial) agar dua admin yang mengaktifkan bersamaan
 * tidak bisa menghasilkan dua baris aktif. Sintaks ini sama untuk PostgreSQL dan SQLite (tes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX academic_years_single_active ON academic_years (is_active) WHERE is_active');
        DB::statement('CREATE UNIQUE INDEX semesters_single_active ON semesters (is_active) WHERE is_active');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS academic_years_single_active');
        DB::statement('DROP INDEX IF EXISTS semesters_single_active');
    }
};
