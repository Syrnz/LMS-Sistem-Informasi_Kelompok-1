<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Email harus berdomain kampus (config lms.allowed_email_domains). Kosong = lolos. */
class CampusEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domains = config('lms.allowed_email_domains', []);

        if ($domains === []) {
            return;
        }

        $domain = mb_strtolower((string) substr(strrchr((string) $value, '@') ?: '', 1));

        foreach ($domains as $allowed) {
            $allowed = mb_strtolower($allowed);

            if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                return;
            }
        }

        $fail('Gunakan email kampus ('.implode(', ', $domains).').');
    }
}
