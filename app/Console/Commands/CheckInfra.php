<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class CheckInfra extends Command
{
    protected $signature = 'lms:check-infra {--disk=supabase : Nama disk storage yang diuji} {--skip-storage : Lewati tes storage}';

    protected $description = 'Spike Fase 0: uji koneksi database Supabase, dukungan UUID, dan Supabase Storage.';

    /** @var array<int, array{string, string, string}> */
    private array $rows = [];

    public function handle(): int
    {
        $this->checkDatabase();

        if (! $this->option('skip-storage')) {
            $this->checkStorage((string) $this->option('disk'));
        }

        $this->table(['Pemeriksaan', 'Hasil', 'Detail'], $this->rows);

        $failed = collect($this->rows)->contains(fn ($row) => $row[1] === 'GAGAL');

        $failed
            ? $this->error('Ada pemeriksaan yang gagal. Perbaiki sebelum lanjut ke Fase 1.')
            : $this->info('Semua pemeriksaan lolos.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function checkDatabase(): void
    {
        $this->probe('DB: koneksi', function () {
            $row = DB::selectOne('select version() as v, current_user as u, current_database() as d');

            return "{$row->d} sebagai {$row->u} | ".Str::limit($row->v, 40);
        });

        $this->probe('DB: host/port', fn () => config('database.connections.pgsql.host').':'.config('database.connections.pgsql.port'));

        $this->probe('DB: gen_random_uuid()', fn () => (string) DB::selectOne('select gen_random_uuid() as id')->id);

        $this->probe('DB: tulis/rollback (transaksi)', function () {
            DB::beginTransaction();
            try {
                DB::statement('create temporary table lms_spike (id uuid primary key default gen_random_uuid(), v varchar(20) check (v in (\'a\',\'b\')))');
                DB::insert("insert into lms_spike (v) values ('a')");
                $count = DB::selectOne('select count(*) as c from lms_spike')->c;
            } finally {
                DB::rollBack();
            }

            return "insert + CHECK OK ({$count} baris), di-rollback";
        });
    }

    private function checkStorage(string $disk): void
    {
        if (! config("filesystems.disks.{$disk}")) {
            $this->rows[] = ["Storage: disk '{$disk}'", 'GAGAL', 'Disk belum didefinisikan di config/filesystems.php'];

            return;
        }

        $path = 'spike/'.Str::uuid().'.txt';
        $storage = Storage::disk($disk);

        $this->probe('Storage: upload', function () use ($storage, $path) {
            if (! $storage->put($path, 'lms-spike')) {
                throw new \RuntimeException('put() mengembalikan false');
            }

            return $path;
        });

        $this->probe('Storage: download', fn () => 'isi: '.$storage->get($path));

        $this->probe('Storage: signed URL', function () use ($storage, $path) {
            $url = $storage->temporaryUrl($path, now()->addMinutes(5));

            return Str::limit(preg_replace('/\?.*/', '?…', $url), 70);
        });

        $this->probe('Storage: hapus', function () use ($storage, $path) {
            $storage->delete($path);

            return $storage->exists($path) ? throw new \RuntimeException('file masih ada') : 'terhapus';
        });
    }

    private function probe(string $label, callable $check): void
    {
        try {
            $this->rows[] = [$label, 'OK', (string) $check()];
        } catch (Throwable $e) {
            $this->rows[] = [$label, 'GAGAL', Str::limit($e->getMessage(), 90)];
        }
    }
}
