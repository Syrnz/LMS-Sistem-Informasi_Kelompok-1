<?php

namespace App\Console\Commands;

use App\Services\Learning\QuizAttemptService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lms:expire-quiz-attempts')]
#[Description('Tutup dan nilai otomatis percobaan kuis yang melewati batas waktu')]
class ExpireQuizAttempts extends Command
{
    public function handle(QuizAttemptService $attempts): int
    {
        $count = $attempts->expireDueAttempts();
        $this->info("{$count} percobaan kuis kedaluwarsa diproses.");

        return self::SUCCESS;
    }
}
