<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneNotificationsCommand extends Command
{
    protected $signature = 'lms:prune-notifications';

    protected $description = 'Hapus notifikasi lama: yang sudah dibaca >90 hari dan semua yang >180 hari.';

    public function handle(): int
    {
        $allCutoff = now()->subDays(180);
        $readCutoff = now()->subDays(90);

        $deletedOld = DB::table('notifications')
            ->where('created_at', '<', $allCutoff)
            ->delete();

        $deletedRead = DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('created_at', '<', $readCutoff)
            ->delete();

        $this->info("Notifikasi dihapus: {$deletedOld} (>180 hari) dan {$deletedRead} (sudah dibaca >90 hari).");

        return self::SUCCESS;
    }
}
