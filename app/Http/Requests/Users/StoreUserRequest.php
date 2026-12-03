<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Rules\CampusEmail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUserRequest extends UserRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:255', new CampusEmail, Rule::unique('users', 'email')->whereNull('deleted_at')],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->assignableRoles())],
            'profile_type' => ['required', Rule::in(['student', 'lecturer', 'none'])],
            'study_program_id' => ['required_unless:profile_type,none', 'nullable', ...$this->programRules()],
            'nim' => ['required_if:profile_type,student', 'nullable', 'string', 'max:30', Rule::unique('students', 'nim')],
            'entry_year' => ['required_if:profile_type,student', 'nullable', 'integer', 'between:1990,2100'],
            'nidn' => ['required_if:profile_type,lecturer', 'nullable', 'string', 'max:30', Rule::unique('lecturers', 'nidn')],
            'academic_rank' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:25'],
            'profile_status' => ['nullable', Rule::in(['active', 'inactive', 'graduated', 'dropped'])],
            'scope_study_program_ids' => $this->scopeRules(),
            'scope_study_program_ids.*' => ['uuid', Rule::exists('study_programs', 'id')],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $roles = (array) $this->input('roles', []);
            $type = $this->input('profile_type');

            $isStudent = in_array('mahasiswa', $roles, true);
            $isLecturer = in_array('dosen', $roles, true);

            if ($isStudent && $isLecturer) {
                $validator->errors()->add('roles', 'Role mahasiswa dan dosen tidak boleh digabung.');
            } elseif ($isStudent !== ($type === 'student')) {
                $validator->errors()->add('profile_type', 'Role mahasiswa harus memakai profil mahasiswa (dan sebaliknya).');
            } elseif ($type === 'lecturer' && ! $isLecturer) {
                $validator->errors()->add('profile_type', 'Profil dosen memerlukan role dosen.');
            } elseif ($isLecturer && $type !== 'lecturer') {
                $validator->errors()->add('profile_type', 'Role dosen harus memakai profil dosen.');
            }

            if ($type === 'lecturer' && in_array($this->input('profile_status'), ['graduated', 'dropped'], true)) {
                $validator->errors()->add('profile_status', 'Status dosen hanya active atau inactive.');
            }

            if (array_intersect(['admin_prodi', 'kaprodi'], $roles) && empty($this->input('scope_study_program_ids'))) {
                $validator->errors()->add('scope_study_program_ids', 'Pilih minimal satu prodi untuk Admin Prodi/Kaprodi.');
            }
        }];
    }
}
