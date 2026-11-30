<?php

namespace App\Http\Requests\Users;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(RoleName::values())],
            'study_program_id' => ['nullable', 'uuid'],
            'is_active' => ['nullable', 'boolean'],
            'trashed' => ['nullable', Rule::in(['only'])],
            'per_page' => ['nullable', 'integer', 'between:5,100'],
        ];
    }
}
