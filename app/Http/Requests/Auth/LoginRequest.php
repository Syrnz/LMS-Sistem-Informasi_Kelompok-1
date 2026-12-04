<?php

namespace App\Http\Requests\Auth;

use App\Rules\RecaptchaRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];

        if (! $this->is('api/*')) {
            $rules['g-recaptcha-response'] = [
                Rule::requiredIf((bool) config('services.recaptcha.enabled')),
                'nullable',
                'string',
                new RecaptchaRule,
            ];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'g-recaptcha-response.required' => 'Silakan centang reCAPTCHA terlebih dahulu.',
            'g-recaptcha-response.string' => 'Token reCAPTCHA tidak valid.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'login' => 'email/NIM/NIDN',
            'password' => 'kata sandi',
            'g-recaptcha-response' => 'reCAPTCHA',
        ];
    }
}
