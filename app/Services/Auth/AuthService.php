<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /** Hash bcrypt tiruan agar waktu respons sama baik akun ada maupun tidak (cegah user enumeration). */
    private const DUMMY_HASH = '$2y$12$lzJn9msjfsVbUbSWDKcq8.I9xxa8vebrsZ0Wm85d1hp7AZsMDJ0qu';

    public function __construct(private readonly AuditLogger $audit) {}

    /** Cari user dari email (tanpa peduli huruf besar/kecil), NIM mahasiswa, atau NIDN dosen. */
    public function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if ($login === '') {
            return null;
        }

        if (str_contains($login, '@')) {
            return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($login)])->first();
        }

        return User::query()
            ->whereHas('student', fn ($q) => $q->where('nim', $login))
            ->orWhereHas('lecturer', fn ($q) => $q->where('nidn', $login))
            ->first();
    }

    /** @throws ValidationException bila kredensial salah atau akun nonaktif */
    public function attempt(string $login, string $password): User
    {
        $user = $this->findByLogin($login);

        $passwordOk = Hash::check($password, $user?->password ?? self::DUMMY_HASH);

        if ($user === null || ! $passwordOk) {
            $this->audit->log('auth.login_failed', 'auth', null, null, ['login' => $login, 'reason' => 'invalid_credentials'], $user?->id);

            throw ValidationException::withMessages(['login' => 'Email/NIM/NIDN atau kata sandi salah.']);
        }

        if (! $user->is_active) {
            $this->audit->log('auth.login_failed', 'auth', null, null, ['login' => $login, 'reason' => 'inactive'], $user->id);

            throw ValidationException::withMessages(['login' => 'Akun Anda dinonaktifkan. Hubungi admin prodi.']);
        }

        return $user;
    }

    public function login(User $user, bool $remember, Request $request): void
    {
        Auth::guard('web')->login($user, $remember);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->audit->log('auth.login', 'auth', $user, userId: $user->id);
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        if ($user) {
            $this->audit->log('auth.logout', 'auth', $user, userId: $user->id);

            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    public function changePassword(User $user, string $newPassword): void
    {
        $user->forceFill([
            'password' => $newPassword, // di-hash oleh cast 'hashed'
            'must_change_password' => false,
        ])->save();

        $this->audit->log('auth.password_changed', 'auth', $user, userId: $user->id);
    }
}
