<?php

namespace App\Http\Requests\Users;

use App\Enums\RoleName;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Aturan bersama untuk membuat/mengubah akun pengguna. */
abstract class UserRequest extends FormRequest
{
    protected function isSuperAdmin(): bool
    {
        return $this->user()->hasRole(RoleName::SuperAdmin->value);
    }

    /** @return array<int, string> */
    protected function assignableRoles(): array
    {
        return RoleName::assignableBy($this->user());
    }

    /** Prodi pada profil harus ada dan (bagi Admin Prodi) berada dalam scope-nya. */
    protected function programRules(): array
    {
        return [
            'uuid',
            Rule::exists('study_programs', 'id'),
            function (string $attribute, mixed $value, Closure $fail) {
                if (! $this->isSuperAdmin() && ! in_array($value, $this->user()->managedStudyProgramIds(), true)) {
                    $fail('Anda tidak berwenang mengelola prodi ini.');
                }
            },
        ];
    }

    /** scope_study_program_ids hanya boleh diatur Super Admin. */
    protected function scopeRules(): array
    {
        return [Rule::prohibitedIf(! $this->isSuperAdmin()), 'array'];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'Email sudah dipakai akun lain.',
            'nim.unique' => 'NIM sudah terdaftar.',
            'nidn.unique' => 'NIDN sudah terdaftar.',
            'scope_study_program_ids.prohibited' => 'Hanya Super Admin yang dapat mengatur cakupan prodi.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'roles' => 'role',
            'roles.*' => 'role',
            'study_program_id' => 'prodi',
            'entry_year' => 'tahun masuk',
            'academic_rank' => 'jabatan akademik',
            'phone' => 'nomor telepon',
            'profile_status' => 'status profil',
            'scope_study_program_ids' => 'cakupan prodi',
            'scope_study_program_ids.*' => 'cakupan prodi',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
