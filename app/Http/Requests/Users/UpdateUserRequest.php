<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Rules\CampusEmail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends UserRequest
{
    private function target(): User
    {
        return $this->route('user');
    }

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->target()) ?? false;
    }

    public function rules(): array
    {
        $target = $this->target();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:255', new CampusEmail, Rule::unique('users', 'email')->whereNull('deleted_at')->ignore($target->id)],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($this->assignableRoles())],
            'study_program_id' => ['sometimes', 'required', ...$this->programRules()],
            'nim' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('students', 'nim')->ignore($target->student?->id)],
            'entry_year' => ['sometimes', 'required', 'integer', 'between:1990,2100'],
            'nidn' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('lecturers', 'nidn')->ignore($target->lecturer?->id)],
            'academic_rank' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:25'],
            'profile_status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'dropped'])],
            'scope_study_program_ids' => $this->scopeRules(),
            'scope_study_program_ids.*' => ['uuid', Rule::exists('study_programs', 'id')],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $target = $this->target();

            if ($this->has('roles')) {
                $roles = (array) $this->input('roles');
                $isStudent = in_array('mahasiswa', $roles, true);
                $isLecturer = in_array('dosen', $roles, true);

                if ($isStudent !== ($target->student !== null) || $isLecturer !== ($target->lecturer !== null)) {
                    $validator->errors()->add('roles', 'Role mahasiswa/dosen harus sesuai jenis profil akun ini dan tidak dapat diubah.');
                }

                if (array_intersect(['admin_prodi', 'kaprodi'], $roles)) {
                    $scope = $this->has('scope_study_program_ids')
                        ? (array) $this->input('scope_study_program_ids')
                        : $target->managedStudyProgramIds();

                    if ($scope === []) {
                        $validator->errors()->add('scope_study_program_ids', 'Pilih minimal satu prodi untuk Admin Prodi/Kaprodi.');
                    }
                }
            }

            if ($target->lecturer && in_array($this->input('profile_status'), ['graduated', 'dropped'], true)) {
                $validator->errors()->add('profile_status', 'Status dosen hanya active atau inactive.');
            }
        }];
    }
}
