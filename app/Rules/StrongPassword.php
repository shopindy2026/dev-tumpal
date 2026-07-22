<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = (string) $value;

        if (preg_match('/\s/u', $password) === 1) {
            $fail('The password must not contain spaces.');
        }

        if (preg_match('/\p{Lu}/u', $password) !== 1) {
            $fail('The password must contain at least one uppercase letter.');
        }

        if (preg_match('/\p{N}/u', $password) !== 1) {
            $fail('The password must contain at least one number.');
        }
    }
}
