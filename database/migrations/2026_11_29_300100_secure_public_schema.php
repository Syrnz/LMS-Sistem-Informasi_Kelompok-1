<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Keamanan Supabase (Addendum §7). Hanya berjalan di PostgreSQL.
 * - audit_logs append-only (trigger).
 * - RLS aktif di semua tabel schema public, tanpa policy.
 * - Role anon & authenticated (Data API Supabase) dicabut haknya.
 * Laravel memakai role pemilik (postgres), sehingga tidak terpengaruh RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // 1) audit_logs append-only. Satu pengecualian: ON DELETE SET NULL pada users
        //    (hanya user_id yang berubah menjadi NULL) tidak boleh diblokir.
        DB::unprepared(<<<'SQL'
        CREATE OR REPLACE FUNCTION audit_logs_block_mutation() RETURNS trigger AS $$
        BEGIN
            IF TG_OP = 'UPDATE'
               AND OLD.user_id IS NOT NULL AND NEW.user_id IS NULL
               AND (to_jsonb(NEW) - 'user_id') = (to_jsonb(OLD) - 'user_id') THEN
                RETURN NEW;
            END IF;

            RAISE EXCEPTION 'audit_logs bersifat append-only (% dilarang)', TG_OP;
        END;
        $$ LANGUAGE plpgsql;
        SQL);

        DB::unprepared('CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs FOR EACH ROW EXECUTE FUNCTION audit_logs_block_mutation()');

        // 2) RLS tanpa policy pada semua tabel public.
        foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'") as $row) {
            DB::statement('ALTER TABLE "'.$row->tablename.'" ENABLE ROW LEVEL SECURITY');
        }

        // 3) Cabut hak role Data API Supabase (jika ada).
        foreach (['anon', 'authenticated'] as $role) {
            if (! DB::selectOne('SELECT 1 AS ok FROM pg_roles WHERE rolname = ?', [$role])) {
                continue;
            }

            DB::statement("REVOKE ALL ON ALL TABLES IN SCHEMA public FROM {$role}");
            DB::statement("REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM {$role}");
            DB::statement("REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM {$role}");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_block_mutation()');

        foreach (DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'") as $row) {
            DB::statement('ALTER TABLE "'.$row->tablename.'" DISABLE ROW LEVEL SECURITY');
        }
        // Hak anon/authenticated sengaja tidak dipulihkan.
    }
};
