<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('manage users');
    }

    public function create(User $actor): bool
    {
        return $actor->can('manage users');
    }

    public function view(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->isNot($target) && $this->manages($actor, $target);
    }

    public function restore(User $actor, User $target): bool
    {
        return $this->manages($actor, $target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->isNot($target) && $this->manages($actor, $target);
    }

    /**
     * Super Admin mengelola semua akun. Admin Prodi hanya mahasiswa/dosen
     * (tanpa role administratif) pada prodi dalam scope-nya.
     */
    private function manages(User $actor, User $target): bool
    {
        if (! $actor->can('manage users')) {
            return false;
        }

        if ($actor->hasRole('super_admin')) {
            return true;
        }

        $hasAdministrativeRole = $target->getRoleNames()
            ->contains(fn (string $role) => ! in_array($role, ['dosen', 'mahasiswa'], true));

        if ($hasAdministrativeRole) {
            return false;
        }

        $programId = $target->student?->study_program_id ?? $target->lecturer?->study_program_id;

        return $programId !== null && in_array($programId, $actor->managedStudyProgramIds(), true);
    }
}
