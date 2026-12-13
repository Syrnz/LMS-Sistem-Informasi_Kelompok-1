<?php

namespace App\Services\Operations;

use App\Services\Learning\QuizAttemptService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Pekerjaan pemeliharaan idempoten untuk endpoint cron harian. Tanpa antrean dan tanpa tabel jobs.
 */
class HousekeepingService
{
    public function __construct(private readonly QuizAttemptService $attempts) {}

    /**
     * @return array{
     *     quiz_attempts_finalized: int,
     *     notifications_deleted: int,
     *     tokens_pruned: int,
     *     orphan_media_deleted: int
     * }
     */
    public function run(): array
    {
        $quizFinalized = $this->attempts->expireDueAttempts();

        $notificationsDeleted = $this->countDelta(
            'notifications',
            fn () => Artisan::call('lms:prune-notifications'),
        );

        $tokensPruned = $this->countDelta(
            'personal_access_tokens',
            fn () => Artisan::call('sanctum:prune-expired', ['--hours' => 24]),
        );

        $mediaDeleted = $this->countDelta(
            'media_files',
            fn () => Artisan::call('lms:cleanup-orphan-media', ['--hours' => 24]),
        );

        return [
            'quiz_attempts_finalized' => $quizFinalized,
            'notifications_deleted' => $notificationsDeleted,
            'tokens_pruned' => $tokensPruned,
            'orphan_media_deleted' => $mediaDeleted,
        ];
    }

    private function countDelta(string $table, callable $command): int
    {
        $before = DB::table($table)->count();
        $command();
        $after = DB::table($table)->count();

        return max(0, $before - $after);
    }
}
