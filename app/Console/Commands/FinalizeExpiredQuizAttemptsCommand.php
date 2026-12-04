<?php

namespace App\Console\Commands;

use App\Services\Learning\QuizAttemptService;
use Illuminate\Console\Command;

class FinalizeExpiredQuizAttemptsCommand extends Command
{
    protected $signature = 'lms:quiz-finalize-expired';

    protected $description = 'Finalisasi percobaan kuis yang telah melewati batas waktu pengerjaan.';

    public function handle(QuizAttemptService $attempts): int
    {
        $expired = $attempts->expireDueAttempts();

        $this->info("Percobaan kuis difinalisasi: {$expired}");

        return self::SUCCESS;
    }
}
