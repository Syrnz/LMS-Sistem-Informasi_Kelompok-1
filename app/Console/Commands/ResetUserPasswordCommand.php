<?php

namespace App\Console\Commands;

use App\Services\Auth\AuthService;
use App\Services\Users\UserService;
use Illuminate\Console\Command;

/**
 * Jalur pemulihan Super Admin tanpa email: reset kata sandi lewat terminal server.
 * Login dapat berupa email, NIM, atau NIDN.
 */
class ResetUserPasswordCommand extends Command
{
    protected $signature = 'lms:reset-password {login : Email, NIM, atau NIDN akun} {--force : Reset tanpa konfirmasi interaktif}';

    protected $description = 'Reset kata sandi akun dari terminal (khusus pemulihan, tanpa email).';

    public function handle(AuthService $auth, UserService $users): int
    {
        $login = trim((string) $this->argument('login'));
        $user = $auth->findByLogin($login);

        if ($user === null) {
            $this->error("Akun dengan login {$login} tidak ditemukan.");

            return self::FAILURE;
        }

        if (! $user->is_active) {
            $this->error("Akun {$user->email} nonaktif. Aktifkan akun terlebih dahulu.");

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            if ($this->option('no-interaction')) {
                $this->error('Gunakan --force bersama --no-interaction untuk reset tanpa konfirmasi.');

                return self::FAILURE;
            }

            if (! $this->confirm("Reset kata sandi {$user->name} ({$user->email})?", false)) {
                $this->warn('Reset dibatalkan.');

                return self::FAILURE;
            }
        }

        $temporary = $users->resetPassword($user, null, 'cli');

        $this->info("Kata sandi sementara: {$temporary}");
        $this->line('Sandi ini hanya ditampilkan sekali. Serahkan langsung kepada pemilik akun; ia wajib menggantinya saat login.');

        return self::SUCCESS;
    }
}
