<?php

namespace App\Services\Users;

use App\Models\Lecturer;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserService
{
    private const WITH = ['roles', 'student.studyProgram', 'lecturer.studyProgram', 'studyPrograms'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Daftar akun yang boleh dilihat $actor, dengan filter dan paginasi. */
    public function paginate(User $actor, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = User::query()->managedBy($actor)->with(self::WITH)->orderBy('name');

        if (($filters['trashed'] ?? null) === 'only') {
            $query->onlyTrashed();
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filters['role'])) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $filters['role']));
        }

        if (! empty($filters['study_program_id'])) {
            $id = $filters['study_program_id'];
            $query->where(fn ($q) => $q
                ->whereHas('student', fn ($s) => $s->where('study_program_id', $id))
                ->orWhereHas('lecturer', fn ($l) => $l->where('study_program_id', $id)));
        }

        if (! empty($filters['q'])) {
            $term = '%'.mb_strtolower(trim($filters['q'])).'%';
            $query->where(fn ($q) => $q
                ->whereRaw('lower(name) like ?', [$term])
                ->orWhereRaw('lower(email) like ?', [$term])
                ->orWhereHas('student', fn ($s) => $s->where('nim', 'like', $term))
                ->orWhereHas('lecturer', fn ($l) => $l->where('nidn', 'like', $term)));
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Buat akun + role + profil (+ scope prodi) dalam satu transaksi.
     * Kata sandi sementara dihasilkan sistem; pengguna wajib menggantinya saat login pertama.
     *
     * @return array{0: User, 1: string} [user, kata sandi sementara]
     */
    public function create(array $data, User $actor): array
    {
        $temporary = $this->temporaryPassword();

        $user = DB::transaction(function () use ($data, $temporary, $actor) {
            $user = User::create([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $temporary,
                'is_active' => $data['is_active'] ?? true,
                'must_change_password' => true,
            ]);

            $user->syncRoles($data['roles']);

            $common = [
                'user_id' => $user->id,
                'study_program_id' => $data['study_program_id'] ?? null,
                'full_name' => $data['name'],
                'phone' => $data['phone'] ?? null,
            ];

            if ($data['profile_type'] === 'student') {
                Student::create($common + [
                    'nim' => $data['nim'],
                    'entry_year' => $data['entry_year'],
                    'status' => $data['profile_status'] ?? 'active',
                ]);
            } elseif ($data['profile_type'] === 'lecturer') {
                Lecturer::create($common + [
                    'nidn' => $data['nidn'],
                    'academic_rank' => $data['academic_rank'] ?? null,
                    'status' => $data['profile_status'] ?? 'active',
                ]);
            }

            if ($actor->hasRole('super_admin') && ! empty($data['scope_study_program_ids'])) {
                $this->syncScope($user, $data['scope_study_program_ids']);
            }

            $this->audit->log('user.created', 'users', $user, null, $this->snapshot($user), $actor->id);

            return $user;
        });

        return [$user->load(self::WITH), $temporary];
    }

    public function update(User $user, array $data, User $actor): User
    {
        $this->guardSelfChange($user, $data, $actor);

        DB::transaction(function () use ($user, $data, $actor) {
            $old = $this->snapshot($user);
            $wasActive = $user->is_active;

            $account = Arr::only($data, ['name', 'email', 'is_active']);
            if (isset($account['email'])) {
                $account['email'] = mb_strtolower($account['email']);
            }
            $user->fill($account)->save();

            if (array_key_exists('roles', $data)) {
                $user->syncRoles($data['roles']);
            }

            $this->updateProfile($user, $data);

            if ($actor->hasRole('super_admin') && array_key_exists('scope_study_program_ids', $data)) {
                $this->syncScope($user, $data['scope_study_program_ids'] ?? []);
            }

            if ($wasActive && ! $user->is_active) {
                $this->revokeAccess($user);
            }

            $this->audit->log('user.updated', 'users', $user, $old, $this->snapshot($user->refresh()), $actor->id);
        });

        return $user->load(self::WITH);
    }

    /** @return string kata sandi sementara baru */
    public function resetPassword(User $user, ?User $actor, string $via = 'admin'): string
    {
        if ($user->trashed()) {
            throw ValidationException::withMessages([
                'user' => 'Akun terhapus tidak dapat direset. Pulihkan akun terlebih dahulu.',
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'user' => 'Akun nonaktif tidak dapat direset. Aktifkan akun terlebih dahulu.',
            ]);
        }

        $temporary = $this->temporaryPassword();

        DB::transaction(function () use ($user, $temporary, $actor, $via) {
            $user->forceFill(['password' => $temporary, 'must_change_password' => true])->save();
            $this->revokeAccess($user);
            $this->audit->log(
                'user.password_reset_by_admin',
                'users',
                $user,
                null,
                ['via' => $via],
                $actor?->id,
            );
        });

        return $temporary;
    }

    public function delete(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            $old = $this->snapshot($user);
            $user->delete(); // soft delete
            $this->revokeAccess($user);
            $this->audit->log('user.deleted', 'users', $user, $old, null, $actor->id);
        });
    }

    public function restore(User $user, User $actor): User
    {
        $user->restore();
        $this->audit->log('user.restored', 'users', $user, null, $this->snapshot($user), $actor->id);

        return $user->load(self::WITH);
    }

    private function updateProfile(User $user, array $data): void
    {
        $profile = $user->student ?? $user->lecturer;

        if ($profile === null) {
            return;
        }

        $fields = Arr::only($data, ['study_program_id', 'phone']);

        if ($profile instanceof Student) {
            $fields += Arr::only($data, ['nim', 'entry_year']);
        } else {
            $fields += Arr::only($data, ['nidn', 'academic_rank']);
        }

        if (array_key_exists('profile_status', $data) && $data['profile_status'] !== null) {
            $fields['status'] = $data['profile_status'];
        }

        if (array_key_exists('name', $data)) {
            $fields['full_name'] = $data['name'];
        }

        $profile->update($fields);
    }

    /** Admin tidak boleh menonaktifkan atau mengubah role akunnya sendiri (cegah terkunci). */
    private function guardSelfChange(User $user, array $data, User $actor): void
    {
        if ($actor->isNot($user)) {
            return;
        }

        $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'];
        $changingRoles = array_key_exists('roles', $data)
            && array_diff($user->getRoleNames()->all(), $data['roles']) !== [];

        if ($deactivating || $changingRoles) {
            throw ValidationException::withMessages([
                $deactivating ? 'is_active' : 'roles' => 'Anda tidak dapat menonaktifkan atau mengurangi role akun Anda sendiri.',
            ]);
        }
    }

    /** Putuskan semua sesi dan token agar perubahan (nonaktif/hapus/reset) langsung berlaku. */
    private function revokeAccess(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();
    }

    /** @param array<int, string> $programIds */
    private function syncScope(User $user, array $programIds): void
    {
        DB::table('user_study_programs')->where('user_id', $user->id)->delete();

        DB::table('user_study_programs')->insert(
            collect($programIds)->unique()->map(fn (string $programId) => [
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'study_program_id' => $programId,
                'created_at' => now(),
            ])->values()->all()
        );
    }

    /** Data non-sensitif untuk audit log (tanpa kata sandi). */
    private function snapshot(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'roles' => $user->getRoleNames()->all(),
        ];
    }

    private function temporaryPassword(): string
    {
        return Str::password(12, letters: true, numbers: true, symbols: false, spaces: false);
    }
}
