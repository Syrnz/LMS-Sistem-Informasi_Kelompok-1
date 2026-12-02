<?php

namespace App\Console\Commands;

use App\Models\MediaFile;
use App\Services\Storage\MediaStorage;
use Illuminate\Console\Command;

class CleanupOrphanMediaCommand extends Command
{
    protected $signature = 'lms:cleanup-orphan-media {--hours=24} {--dry-run}';

    protected $description = 'Hapus metadata dan objek storage berkas yatim yang sudah melewati batas waktu.';

    public function handle(MediaStorage $mediaStorage): int
    {
        $hours = filter_var($this->option('hours'), FILTER_VALIDATE_INT);

        if ($hours === false || $hours < 0) {
            $this->error('Opsi --hours harus berupa bilangan bulat nol atau lebih.');

            return self::FAILURE;
        }

        $cutoff = now()->subHours($hours);
        $processed = 0;
        $dryRun = (bool) $this->option('dry-run');

        MediaFile::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($files) use ($mediaStorage, $dryRun, &$processed) {
                foreach ($files as $media) {
                    if ($mediaStorage->isAttached($media)) {
                        continue;
                    }

                    if ($dryRun) {
                        $this->line("Akan menghapus berkas yatim: {$media->id}");
                    } else {
                        $mediaStorage->delete($media);
                    }

                    $processed++;
                }
            });

        $this->info(($dryRun ? 'Berkas yatim ditemukan: ' : 'Berkas yatim dihapus: ').$processed);

        return self::SUCCESS;
    }
}
